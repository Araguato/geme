<?php

namespace App\Http\Controllers;

use App\Models\CashShift;
use App\Models\Order;
use App\Models\PagoMovilReport;
use App\Models\Product;
use App\Models\Setting;
use App\Services\CustomerIdentity;
use App\Services\ExchangeRateService;
use App\Services\PagoMovil\PagoMovilService;
use App\Services\PreorderService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Pedidos web y encargos para el personal de ventas. */
class PreorderController extends Controller
{
    private const TABS = ['pending' => 'Pendientes', 'completed' => 'Entregados', 'cancelled' => 'Cancelados'];

    public function index(Request $request)
    {
        $tab = array_key_exists($request->query('estado'), self::TABS) ? $request->query('estado') : 'pending';

        $query = Order::preorders()
            ->where('status', $tab)
            ->withSum('payments as paid', 'amount')
            ->withCount('items')
            ->withCount([
                'pagoMovilReports as pending_pagomovil_count' => fn ($q) => $q->where('status', PagoMovilReport::STATUS_PENDING),
            ]);

        if ($tab === 'pending') {
            // Primero lo que vence antes; sin fecha, al final y por antigüedad
            $query->orderByRaw('due_date IS NULL')->orderBy('due_date')->orderBy('created_at');
        } else {
            $query->orderByDesc('updated_at');
        }

        return view('preorders.index', [
            'orders' => $query->paginate(30)->withQueryString(),
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => Order::preorders()->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status'),
            'whatsapp' => Setting::get('business_whatsapp'),
            'pagoMovil' => PagoMovilService::merchantConfig(),
            'banks' => PreorderService::BANKS,
            'pagoMovilDrivers' => PagoMovilService::availableDrivers(),
            'canSettings' => $request->user()->hasAnyRole(['admin', 'supervisor']),
        ]);
    }

    public function settings(Request $request)
    {
        $data = $request->validate([
            'business_whatsapp' => 'nullable|string|max:30',
            'pagomovil_bank' => 'nullable|string|max:4',
            'pagomovil_document' => 'nullable|string|max:20',
            'pagomovil_phone' => 'nullable|string|max:30',
            'pagomovil_holder' => 'nullable|string|max:120',
            'pagomovil_driver' => 'nullable|string|max:30',
        ]);

        if ($request->has('business_whatsapp')) {
            $number = null;
            if (filled($data['business_whatsapp'] ?? null)) {
                $number = CustomerIdentity::phone($data['business_whatsapp']);
                if (!$number) {
                    throw ValidationException::withMessages(['business_whatsapp' => 'Escribe el número completo, por ejemplo 0414 1234567.']);
                }
            }
            Setting::set('business_whatsapp', $number);
        }

        if ($request->hasAny(['pagomovil_bank', 'pagomovil_document', 'pagomovil_phone', 'pagomovil_holder', 'pagomovil_driver'])) {
            $bank = trim((string) ($data['pagomovil_bank'] ?? ''));
            if ($bank !== '' && !isset(PreorderService::BANKS[$bank])) {
                throw ValidationException::withMessages(['pagomovil_bank' => 'Elige un banco receptor válido.']);
            }

            $doc = '';
            if (filled($data['pagomovil_document'] ?? null)) {
                $doc = CustomerIdentity::document($data['pagomovil_document'])
                    ?? throw ValidationException::withMessages(['pagomovil_document' => 'RIF o cédula inválido (ej. J123456789 o V12345678).']);
            }

            $pmPhone = '';
            if (filled($data['pagomovil_phone'] ?? null)) {
                $pmPhone = CustomerIdentity::phone($data['pagomovil_phone'])
                    ?? throw ValidationException::withMessages(['pagomovil_phone' => 'Teléfono de Pago Móvil inválido (ej. 0414 1234567).']);
            }

            $driver = trim((string) ($data['pagomovil_driver'] ?? 'manual'));
            if (!array_key_exists($driver, PagoMovilService::VERIFIERS)) {
                $driver = 'manual';
            }

            Setting::set(PagoMovilService::SETTING_BANK, $bank);
            Setting::set(PagoMovilService::SETTING_DOCUMENT, $doc);
            Setting::set(PagoMovilService::SETTING_PHONE, $pmPhone);
            Setting::set(PagoMovilService::SETTING_HOLDER, trim((string) ($data['pagomovil_holder'] ?? '')));
            Setting::set(PagoMovilService::SETTING_DRIVER, $driver);
        }

        return redirect()->route('preorders.index')->with('success', 'Ajustes de WhatsApp y Pago Móvil guardados.');
    }

    public function create(Request $request)
    {
        return view('preorders.create', [
            'products' => $this->sellableProducts(),
            'canChangePrice' => $request->user()->hasAnyRole(['admin', 'supervisor']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'required|string|max:255',
            'customer_phone' => 'required|string|max:30',
            'customer_document' => 'nullable|string|max:20',
            'due_date' => 'nullable|date',
            'instructions' => 'nullable|string|max:1000',
            'address' => 'nullable|string|max:255',
            'phone_confirmed' => 'nullable|boolean',
            'items' => 'required|array|min:1|max:50',
            'items.*.product_id' => 'nullable|integer',
            'items.*.quantity' => 'nullable|numeric|min:0.001|max:99999',
            'items.*.unit_price' => 'nullable|numeric|min:0',
        ]);

        if (!CustomerIdentity::phone($data['customer_phone'])) {
            throw ValidationException::withMessages(['customer_phone' => 'Escribe el número completo, por ejemplo 0414 1234567.']);
        }
        if (filled($data['customer_document'] ?? null)) {
            $data['customer_document'] = CustomerIdentity::document($data['customer_document'])
                ?? throw ValidationException::withMessages(['customer_document' => 'Cédula o RIF no válido, por ejemplo V12345678.']);
        }

        $canChangePrice = $request->user()->hasAnyRole(['admin', 'supervisor']);
        $lines = [];
        foreach ($data['items'] as $item) {
            if (empty($item['product_id'])) {
                continue;
            }
            $product = Product::sellable()->find($item['product_id']);
            if (!$product || empty($item['quantity'])) {
                throw ValidationException::withMessages(['items' => 'Revisa los productos y sus cantidades.']);
            }
            $price = ($canChangePrice || $product->is_price_change_allowed) && ($item['unit_price'] ?? null) !== null
                ? (float) $item['unit_price']
                : (float) $product->price;
            $lines[] = PreorderService::line($product, (float) $item['quantity'], $price);
        }
        if (!$lines) {
            throw ValidationException::withMessages(['items' => 'Agrega al menos un producto.']);
        }

        $order = PreorderService::create($data, $lines, 'delivery', $request->user());

        if ($request->boolean('phone_confirmed')) {
            PreorderService::confirmPhone($order, $request->user());
        }

        return redirect()->route('preorders.show', $order)->with('success', "Encargo {$order->order_number} registrado.");
    }

    public function show(Request $request, Order $order)
    {
        abort_unless($order->isPreorder(), 404);

        $order->load(['items.product', 'payments', 'pagoMovilReports.reviewer', 'deliveryInfo', 'customerParty', 'salesLocation']);
        $paid = round((float) $order->payments->sum('amount'), 2);
        $balance = round((float) $order->total - $paid, 2);
        $phone = CustomerIdentity::phone($order->customer_phone);
        $pagoMovilPortalUrl = route('public.pagomovil.lookup', ['pedido' => $order->order_number]);

        $message = "Hola {$order->customer_name}, te escribimos por tu pedido {$order->order_number}: total $ "
            . number_format((float) $order->total, 2) . ', pendiente $ ' . number_format($balance, 2) . '.';
        if ($order->status === 'pending' && !$order->is_presupuesto && $balance > 0 && PagoMovilService::isConfigured()) {
            $message .= " Puedes ver los datos y reportar tu Pago Móvil aquí: {$pagoMovilPortalUrl}";
        }

        return view('preorders.show', [
            'order' => $order,
            'paid' => $paid,
            'balance' => $balance,
            'rate' => ExchangeRateService::getRateForDate(now()),
            'whatsappUrl' => $phone ? 'https://wa.me/' . $phone . '?text=' . rawurlencode($message) : null,
            'pagoMovilPortalUrl' => $pagoMovilPortalUrl,
            'pagoMovilConfigured' => PagoMovilService::isConfigured(),
            'methods' => PreorderService::METHODS,
            'banks' => PreorderService::BANKS,
            'products' => $order->status === 'pending' ? $this->sellableProducts() : collect(),
            'canManage' => $request->user()->hasAnyRole(['admin', 'supervisor']),
            'hasShift' => CashShift::activeFor($request->user()) !== null,
        ]);
    }

    public function update(Request $request, Order $order)
    {
        $data = $request->validate([
            'items' => 'nullable|array',
            'items.*.quantity' => 'required|numeric|min:0|max:99999',
            'items.*.unit_price' => 'required|numeric|min:0',
            'new.product_id' => 'nullable|integer',
            'new.quantity' => 'nullable|required_with:new.product_id|numeric|min:0.001|max:99999',
            'new.unit_price' => 'nullable|numeric|min:0',
            'due_date' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
        ]);

        $newLine = !empty($data['new']['product_id']) ? $data['new'] : null;

        PreorderService::update($order, $request->user(), $data['items'] ?? [], $newLine, $data['due_date'] ?? null, $data['notes'] ?? null);

        return redirect()->route('preorders.show', $order)->with('success', 'Pedido actualizado.');
    }

    public function confirmPhone(Request $request, Order $order)
    {
        PreorderService::confirmPhone($order, $request->user());

        return redirect()->route('preorders.show', $order)->with('success', 'Teléfono confirmado.');
    }

    public function payment(Request $request, Order $order)
    {
        $data = $request->validate($this->paymentRules() + ['amount' => 'required|numeric|min:0.01']);

        PreorderService::registerPayment($order, $request->user(), $data);

        return redirect()->route('preorders.show', $order)->with('success', 'Abono registrado en tu caja.');
    }

    public function approvePagoMovil(Request $request, Order $order, PagoMovilReport $report)
    {
        abort_unless($order->isPreorder() && $report->order_id === $order->id, 404);

        PagoMovilService::approveReport($report, $request->user());

        return redirect()->route('preorders.show', $order)
            ->with('success', "Pago Móvil ref. {$report->reference} confirmado y abonado en tu caja.");
    }

    public function rejectPagoMovil(Request $request, Order $order, PagoMovilReport $report)
    {
        abort_unless($order->isPreorder() && $report->order_id === $order->id, 404);

        $data = $request->validate([
            'reason' => 'required|string|min:3|max:255',
        ], [
            'reason.required' => 'Indica el motivo del rechazo (ej. referencia no encontrada en banco).',
        ]);

        PagoMovilService::rejectReport($report, $request->user(), $data['reason']);

        return redirect()->route('preorders.show', $order)
            ->with('success', "Reporte ref. {$report->reference} marcado como rechazado.");
    }

    public function deliver(Request $request, Order $order)
    {
        $data = $request->validate($this->paymentRules() + ['document_kind' => 'required|in:factura,nota_entrega']);

        $order = PreorderService::deliver($order, $request->user(), $data, $data['document_kind'] === 'nota_entrega');

        return redirect()->route('pos.ticket', $order)->with('success', 'Pedido entregado y registrado como venta.');
    }

    public function cancel(Request $request, Order $order)
    {
        $data = $request->validate(['reason' => 'required|string|min:5|max:255'], [
            'reason.required' => 'Indica el motivo de la cancelación.',
            'reason.min' => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        PreorderService::cancel($order, $request->user(), $data['reason']);

        return redirect()->route('preorders.show', $order)->with('success', 'Pedido cancelado.');
    }

    /** Convierte un presupuesto web en pedido: verifica disponibilidad y queda listo para abonos y entrega. */
    public function convert(Request $request, Order $order)
    {
        try {
            PreorderService::convertPresupuesto($order, $request->user());
        } catch (\Illuminate\Validation\ValidationException $e) {
            return redirect()->route('preorders.show', $order)
                ->with('error', collect($e->errors())->flatten()->first());
        }

        return redirect()->route('preorders.show', $order)->with('success', 'Presupuesto convertido en pedido.');
    }

    private function paymentRules(): array
    {
        return [
            'method' => 'nullable|string|max:20',
            'currency' => 'nullable|in:usd,bs',
            'reference' => 'nullable|string|max:40',
            'payer_bank' => 'nullable|string|max:4',
            'payer_document' => 'nullable|string|max:20',
            'payer_phone' => 'nullable|string|max:30',
            'verified' => 'nullable|boolean',
        ];
    }

    private function sellableProducts()
    {
        return Product::sellable()->orderBy('name')->get(['id', 'name', 'price', 'is_price_change_allowed']);
    }
}
