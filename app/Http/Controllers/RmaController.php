<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemSerial;
use App\Models\Party;
use App\Models\Product;
use App\Models\RmaCase;
use App\Models\Supplier;
use App\Services\RmaService;
use App\Services\WarrantyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Garantías y devoluciones (RMA). */
class RmaController extends Controller
{
    public function index(Request $request)
    {
        $status = $request->input('status', 'open');
        $q = trim((string) $request->input('q', ''));

        $cases = RmaCase::with(['creator:id,name', 'supplier.party:id,name'])
            ->when($status === 'open', fn ($query) => $query->open())
            ->when($status !== 'open' && $status !== 'all' && isset(RmaCase::STATUS_LABELS[$status]), fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($q) {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $query->where(fn ($w) => $w->where('number', 'like', $like)
                    ->orWhere('serial', 'like', $like)
                    ->orWhere('replacement_serial', 'like', $like)
                    ->orWhere('customer_name', 'like', $like)
                    ->orWhere('customer_phone', 'like', $like)
                    ->orWhere('product_name', 'like', $like));
            })
            ->orderByRaw("CASE WHEN status IN ('received','in_review','at_supplier') THEN 0 WHEN status = 'resolved' THEN 1 ELSE 2 END")
            ->orderBy('received_at')
            ->paginate(30)
            ->withQueryString();

        $counts = RmaCase::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status');
        $overdue = RmaCase::open()->where('received_at', '<', now()->subDays(15))->count();

        return view('rma.index', compact('cases', 'counts', 'status', 'q', 'overdue'));
    }

    public function create(Request $request)
    {
        $q = trim((string) $request->input('q', ''));
        $selectedItem = $request->filled('order_item_id')
            ? OrderItem::with(['order.customerParty', 'product', 'serials'])->find($request->input('order_item_id'))
            : null;
        $presetSerial = $request->input('serial');

        $serialMatch = null;
        $orders = collect();
        $products = collect();

        if (!$selectedItem && $q !== '') {
            $serialMatch = WarrantyService::findSoldSerial($q);
            if ($serialMatch) {
                $selectedItem = $serialMatch->orderItem->load(['order.customerParty', 'product', 'serials']);
                $presetSerial = $serialMatch->serial;
            } else {
                $like = '%' . addcslashes($q, '%_\\') . '%';
                $orders = Order::with(['items.product', 'items.serials', 'customerParty:id,name'])
                    ->where('status', 'completed')
                    ->where(fn ($w) => $w->where('order_number', 'like', $like)
                        ->orWhere('external_invoice_number', 'like', $like)
                        ->orWhere('delivery_note_number', 'like', $like)
                        ->orWhere('customer_name', 'like', $like)
                        ->orWhereHas('customerParty', fn ($p) => $p->where('name', 'like', $like)->orWhere('document_number', 'like', $like)))
                    ->latest('id')
                    ->limit(10)
                    ->get();
                $products = Product::searchTerm($q)->orderBy('name')->limit(20)->get(['id', 'name', 'sku']);
            }
        }

        $warranty = $selectedItem ? WarrantyService::statusFor($selectedItem) : null;
        $customers = Party::where('type', 'customer')->where('is_active', true)->orderBy('name')->limit(500)->get(['id', 'name', 'phone']);

        return view('rma.create', compact('q', 'selectedItem', 'presetSerial', 'orders', 'products', 'warranty', 'customers'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'order_item_id' => 'nullable|exists:order_items,id',
            'product_id' => 'nullable|required_without:order_item_id|exists:products,id',
            'serial' => 'nullable|string|max:100',
            'quantity' => 'required|numeric|min:0.001',
            'customer_party_id' => 'nullable|exists:parties,id',
            'customer_name' => 'nullable|string|max:255',
            'customer_phone' => 'nullable|string|max:50',
            'failure_description' => 'required|string|min:5|max:2000',
            'received_condition' => 'nullable|string|max:2000',
        ], [
            'failure_description.required' => 'Describe la falla que reporta el cliente.',
            'product_id.required_without' => 'Busca la venta o elige el producto recibido.',
        ]);

        try {
            $case = RmaService::open($data, $request->user(), $request->ip(), $request->userAgent());
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        return redirect()->route('rma.show', $case)
            ->with('success', "Caso {$case->number} abierto. Imprime el comprobante para el cliente.");
    }

    public function show(RmaCase $rma)
    {
        $rma->load(['order', 'orderItem.serials', 'product', 'customerParty', 'supplier.party', 'creditNote', 'creator', 'resolver', 'events.user']);
        $suppliers = Supplier::with('party:id,name')->get()->sortBy(fn ($s) => $s->party?->name)->values();
        $maxRefund = RmaService::maxRefund($rma);
        $canRefund = request()->user()?->hasAnyRole(RmaService::REFUND_ROLES) ?? false;

        return view('rma.show', ['case' => $rma, 'suppliers' => $suppliers, 'maxRefund' => $maxRefund, 'canRefund' => $canRefund]);
    }

    public function receipt(RmaCase $rma)
    {
        $rma->load(['order.salesLocation', 'creator', 'events.user']);

        return view('rma.receipt', ['case' => $rma]);
    }

    public function review(Request $request, RmaCase $rma)
    {
        $data = $request->validate(['diagnosis' => 'nullable|string|max:2000']);

        return $this->run($rma, fn () => RmaService::review($rma, $request->user(), $data['diagnosis'] ?? null), 'Caso en revisión.');
    }

    public function sendToSupplier(Request $request, RmaCase $rma)
    {
        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'supplier_reference' => 'nullable|string|max:255',
            'note' => 'nullable|string|max:1000',
        ], ['supplier_id.required' => 'Elige el proveedor.']);

        return $this->run($rma, fn () => RmaService::sendToSupplier($rma, $request->user(), (int) $data['supplier_id'], $data['supplier_reference'] ?? null, $data['note'] ?? null), 'Enviado al proveedor.');
    }

    public function supplierReturn(Request $request, RmaCase $rma)
    {
        $data = $request->validate([
            'supplier_result' => ['required', Rule::in(array_keys(RmaCase::SUPPLIER_RESULT_LABELS))],
            'supplier_credit_amount' => 'nullable|required_if:supplier_result,credited|numeric|min:0.01',
            'note' => 'nullable|string|max:1000',
        ]);

        return $this->run($rma, fn () => RmaService::supplierReturn(
            $rma, $request->user(), $data['supplier_result'],
            isset($data['supplier_credit_amount']) ? (float) $data['supplier_credit_amount'] : null,
            $data['note'] ?? null
        ), 'Respuesta del proveedor registrada.');
    }

    public function resolve(Request $request, RmaCase $rma)
    {
        $data = $request->validate([
            'resolution' => ['required', Rule::in(array_keys(RmaCase::RESOLUTION_LABELS))],
            'notes' => 'nullable|string|max:1000',
            'disposition' => ['nullable', Rule::in(array_keys(RmaCase::DISPOSITION_LABELS))],
            'replacement_serial' => 'nullable|string|max:100',
            'refund_amount' => 'nullable|numeric|min:0.01',
            'refund_method' => 'nullable|in:cash,card,transfer,pagomovil,punto,other',
        ]);

        return $this->run($rma, fn () => RmaService::resolve($rma, $request->user(), $data, $request->ip(), $request->userAgent()), 'Caso resuelto. Avisa al cliente para que lo retire.');
    }

    public function deliver(Request $request, RmaCase $rma)
    {
        $data = $request->validate(['note' => 'nullable|string|max:1000']);

        return $this->run($rma, fn () => RmaService::deliver($rma, $request->user(), $data['note'] ?? null), 'Entregado al cliente. Caso cerrado.');
    }

    public function cancel(Request $request, RmaCase $rma)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:500'], ['reason.required' => 'Indica por qué se cancela.']);

        return $this->run($rma, fn () => RmaService::cancel($rma, $request->user(), $data['reason']), 'Caso cancelado.');
    }

    /** Seriales de una línea ya vendida (pedidos entregados, ventas anteriores al módulo). */
    public function storeSerials(Request $request, OrderItem $item)
    {
        $data = $request->validate(['serials' => 'required|string|max:5000']);
        $item->load(['product', 'serials', 'order']);

        if (!$item->product || $item->order?->status !== 'completed') {
            return back()->with('error', 'Solo se registran seriales en ventas completadas.');
        }

        $new = WarrantyService::parseSerials($data['serials']);
        $existing = $item->serials->pluck('serial')->all();
        $new = array_values(array_diff($new, $existing));
        $free = (int) floor((float) $item->quantity) - count($existing);

        if ($new === []) {
            return back()->with('error', 'Esos seriales ya estaban registrados.');
        }
        if (count($new) > $free) {
            return back()->with('error', "Solo faltan {$free} serial(es) en esa línea.");
        }

        try {
            WarrantyService::assertSerials($item->product, count($new), $new, 'serials', null, false);
        } catch (ValidationException $e) {
            return back()->with('error', collect($e->errors())->flatten()->first());
        }

        WarrantyService::attachSerials($item, $new);

        return back()->with('success', count($new) . ' serial(es) registrado(s).');
    }

    private function run(RmaCase $rma, callable $action, string $success)
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return redirect()->route('rma.show', $rma)->withErrors($e->errors())->withInput()
                ->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('rma.show', $rma)->with('success', $success);
    }
}
