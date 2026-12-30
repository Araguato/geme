<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\CashShift;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesLocation;
use App\Models\Warehouse;
use App\Services\ExchangeRateService;
use App\Services\WarrantyService;
use App\Services\Fiscal\FiscalEmissionService;
use App\Services\Fiscal\FiscalPayloadBuilder;
use App\Services\FiscalIntegrityService;
use App\Services\FiscalLedgerService;
use App\Services\InventoryService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class PosController extends Controller
{
    public function index()
    {
        $activeShift = CashShift::activeFor(Auth::user());
        $products = Product::where('is_active', true)
            ->where('is_raw_material', false)
            ->where(function ($q) {
                $q->whereNull('category_id')
                  ->orWhereHas('category', fn ($cq) => $cq->where('is_active', true));
            })
            ->with(['category', 'images', 'mainImage', 'parent.category', 'barcodes', 'stockItems.warehouse', 'stockItems.location'])
            ->where(function ($q) {
                $q->whereNull('parent_product_id')->whereDoesntHave('variants')
                  ->orWhereNotNull('parent_product_id');
            })
            ->orderBy('name')
            ->get();

        $categoryCounts = $products
            ->groupBy(fn ($p) => ($p->category ?? $p->parent?->category)?->id ?? 'none')
            ->map->count();

        $categories = $products
            ->map(fn ($p) => $p->category ?? $p->parent?->category)
            ->filter()
            ->unique('id')
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->values();

        $uncategorizedCount = (int) ($categoryCounts['none'] ?? 0);

        // Agrupación automática por prefijo (ej. "Tecno · Cables" -> grupo "Tecno", etiqueta "Cables")
        // solo cuando 2 o más categorías comparten el mismo prefijo.
        $parsedPrefixes = $categories->mapWithKeys(function ($cat) {
            if (preg_match('/^([^·\/]+?)\s*(?:·|\/)\s*(.+)$/u', $cat->name, $m)) {
                return [$cat->id => ['prefix' => trim($m[1]), 'short' => trim($m[2])]];
            }
            return [$cat->id => ['prefix' => null, 'short' => $cat->name]];
        });

        $prefixCounts = $parsedPrefixes
            ->pluck('prefix')
            ->filter()
            ->countBy();

        $sharedPrefixes = $prefixCounts->filter(fn ($count) => $count >= 2)->keys()->all();

        $categoryItems = $categories->map(function ($cat) use ($parsedPrefixes, $sharedPrefixes, $categoryCounts) {
            $parsed = $parsedPrefixes[$cat->id];
            $hasSharedPrefix = $parsed['prefix'] !== null && in_array($parsed['prefix'], $sharedPrefixes, true);
            return [
                'id' => $cat->id,
                'name' => $cat->name,
                'short_name' => $hasSharedPrefix ? $parsed['short'] : $cat->name,
                'group' => $hasSharedPrefix ? $parsed['prefix'] : (count($sharedPrefixes) > 0 ? 'Otras' : ''),
                'image_path' => $cat->image_path,
                'count' => (int) ($categoryCounts[$cat->id] ?? 0),
            ];
        })->values();

        $categoryGroups = $categoryItems
            ->pluck('group')
            ->filter(fn ($g) => $g !== '')
            ->countBy()
            ->all();

        $customers = Party::where('is_active', true)
            ->whereNotNull('document_number')
            ->orderBy('name')
            ->get(['id', 'name', 'document_number', 'document_type']);

        $salesLocations = SalesLocation::where('is_active', true)->orderBy('name')->get();

        // Depósito del negocio donde está abierta la caja; si solo existe un depósito activo
        // en la instalación, se usa por defecto sin exigir configuración adicional.
        $shopWarehouseId = $activeShift
            ? ($activeShift->salesLocation?->warehouse_id ?? Warehouse::soleActiveId())
            : null;
        $canChangePrice = $this->canChangePrice();

        return view('pos.index', compact(
            'activeShift', 'products', 'categories', 'categoryItems', 'categoryGroups',
            'categoryCounts', 'uncategorizedCount',
            'customers', 'salesLocations',
            'shopWarehouseId', 'canChangePrice'
        ));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_name' => 'nullable|string|max:255',
            'customer_party_id' => 'nullable|exists:parties,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity' => 'required|numeric|min:0.001',
            'items.*.unit_price' => 'required|numeric|min:0',
            'items.*.warehouse_id' => 'nullable|exists:warehouses,id',
            'items.*.location_id' => 'nullable|exists:locations,id',
            'items.*.serials' => 'nullable|string|max:5000',
            'document_kind' => 'nullable|in:factura,nota_entrega',
            'payments' => 'nullable|array|min:1|max:5',
            'payments.*.method' => 'required_with:payments|in:cash,cash_bs,card,transfer,pagomovil,punto,cashea,other',
            'payments.*.amount' => 'nullable|numeric|min:0',
            'payments.*.amount_bs' => 'nullable|numeric|min:0',
            'payments.*.reference' => 'nullable|string|max:255',
            'payment.method' => 'required_without:payments|in:cash,card,transfer,pagomovil,punto,cashea,other',
            'payment.amount' => 'required_without:payments|numeric|min:0',
            'payment.reference' => 'nullable|string|max:255',
            'payment.cashea_initial_percentage' => 'nullable|required_if:payment.method,cashea|numeric|min:0|max:100',
        ]);

        // Pago mixto: la forma nueva es `payments` (una fila por forma de pago); `payment`
        // singular se acepta por compatibilidad con clientes y pruebas existentes y siempre
        // cobra el total, como hasta ahora.
        $isLegacyPayment = !$request->filled('payments');
        $paymentsList = $isLegacyPayment
            ? [$data['payment']]
            : $request->input('payments');

        foreach ($paymentsList as $i => $row) {
            if (($row['method'] ?? '') === 'cash_bs' && (float) ($row['amount_bs'] ?? 0) <= 0) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    "payments.$i.amount_bs" => 'El pago en efectivo Bs necesita el monto en bolívares.',
                ]);
            }
        }

        if (count($paymentsList) > 1 && collect($paymentsList)->contains(fn ($row) => ($row['method'] ?? '') === 'cashea')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'payments' => 'Cashea se cobra sola: no se puede mezclar con otras formas de pago.',
            ]);
        }

        $isCashea = collect($paymentsList)->contains(fn ($row) => ($row['method'] ?? '') === 'cashea');
        $isDeliveryNote = ($data['document_kind'] ?? 'factura') === 'nota_entrega';
        // La nota de entrega (venta sin facturar ese día) es decisión de gerencia, no del cajero.
        if ($isDeliveryNote && !$request->user()?->hasAnyRole(['admin', 'supervisor'])) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'document_kind' => 'Solo administración o supervisión pueden vender con nota de entrega.',
            ]);
        }
        $orderTotal = 0;

        $activeShift = CashShift::activeFor(Auth::user());
        if (!$activeShift) {
            return redirect()->route('pos.index')->with('error', 'Abre tu turno de caja antes de registrar ventas.');
        }

        $canChangePrice = $this->canChangePrice();
        $shopWarehouseId = $activeShift->salesLocation?->warehouse_id ?? Warehouse::soleActiveId();

        $order = DB::transaction(function () use ($data, $activeShift, $isCashea, $isDeliveryNote, $canChangePrice, $shopWarehouseId, $paymentsList, $isLegacyPayment) {
            $order = Order::create([
                'order_number' => $this->generateOrderNumber(),
                'user_id' => Auth::id(),
                'sales_location_id' => $activeShift->sales_location_id,
                'customer_name' => $data['customer_name'] ?? null,
                'customer_party_id' => $data['customer_party_id'] ?? null,
                'type' => 'pos',
                'status' => 'completed',
                'payment_status' => 'paid',
                'subtotal' => 0,
                'tax' => 0,
                'discount' => 0,
                'total' => 0,
                'exchange_rate' => ExchangeRateService::getRateForDate(now()) ?: null,
                'cash_shift_id' => $activeShift->id,
                'is_delivery_note' => $isDeliveryNote,
                'delivery_note_number' => $isDeliveryNote ? $this->generateDeliveryNoteNumber() : null,
            ]);

            $subtotal = 0;
            $tax = 0;

            foreach ($data['items'] as $item) {
                $product = Product::find($item['product_id']);
                $qty = (float) $item['quantity'];
                // El precio enviado solo se acepta si quien vende puede cambiarlo
                $price = ($canChangePrice || $product->is_price_change_allowed)
                    ? (float) $item['unit_price']
                    : (float) $product->price;
                $taxRate = (float) ($product->tax_rate ?? 0);
                $lineSubtotal = round($qty * $price, 2);
                $lineTax = round($lineSubtotal * ($taxRate / 100), 2);

                // Seriales/IMEI: obligatorios (uno por unidad) si el producto los exige
                $serials = WarrantyService::parseSerials($item['serials'] ?? null);
                WarrantyService::assertSerials($product, $qty, $serials);

                // La línea guarda de dónde salió realmente el stock, no lo que mandó el formulario
                $stockItem = InventoryService::consumeSaleItem(
                    $product,
                    $qty,
                    $item['warehouse_id'] ?? null,
                    $item['location_id'] ?? null,
                    $order,
                    Auth::id(),
                    $shopWarehouseId
                );

                $orderItem = OrderItem::create(array_merge([
                    'order_id' => $order->id,
                    'product_id' => $product->id,
                    'name' => $product->name,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $lineTax,
                    'total' => $lineSubtotal + $lineTax,
                    'warehouse_id' => $stockItem?->warehouse_id,
                    'location_id' => $stockItem?->location_id,
                ], WarrantyService::snapshot($product)));

                WarrantyService::attachSerials($orderItem, $serials);

                $subtotal += $lineSubtotal;
                $tax += $lineTax;
            }

            $total = round($subtotal + $tax, 2);

            $order->update([
                'subtotal' => $subtotal,
                'tax' => $tax,
                'total' => $total,
            ]);

            $rate = (float) (ExchangeRateService::getRateForDate(now()) ?: 0);

            // Lo cobrado es el total calculado aquí. Con pago mixto, la suma de las
            // filas debe cuadrar con el total; la forma antigua siempre cobra el total.
            if (!$isLegacyPayment) {
                $sum = round(collect($paymentsList)->sum(function ($row) use ($rate) {
                    if (($row['method'] ?? '') === 'cash_bs' && $rate > 0) {
                        return (float) ($row['amount'] ?? 0) > 0
                            ? (float) $row['amount']
                            : round((float) ($row['amount_bs'] ?? 0) / $rate, 2);
                    }

                    return (float) ($row['amount'] ?? 0);
                }), 2);
                if (abs($sum - $total) > 0.01) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'payments' => 'La suma de los pagos ($ ' . number_format($sum, 2) . ') no cuadra con el total de la venta ($ ' . number_format($total, 2) . ').',
                    ]);
                }
            } elseif (count($paymentsList) === 1 && ($paymentsList[0]['method'] ?? '') !== 'cashea') {
                $paymentsList[0]['amount'] = $total;
            }

            foreach ($paymentsList as $row) {
                $paymentData = [
                    'order_id' => $order->id,
                    'cash_shift_id' => $activeShift->id,
                    'method' => $row['method'],
                    'amount' => (float) ($row['amount'] ?? 0),
                    'reference' => $row['reference'] ?? null,
                ];

                if ($row['method'] === 'cash_bs') {
                    if ($rate <= 0) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'payments' => 'No hay tasa BCV del día para cobrar en efectivo Bs.',
                        ]);
                    }
                    $paymentData['amount'] = (float) ($row['amount'] ?? 0) > 0
                        ? (float) $row['amount']
                        : round((float) $row['amount_bs'] / $rate, 2);
                    $paymentData['amount_bs'] = (float) $row['amount_bs'];
                    $paymentData['exchange_rate'] = $rate;
                }

                if ($row['method'] === 'cashea') {
                    $percentage = (float) ($row['cashea_initial_percentage'] ?? 0);
                    $initialAmount = round($total * ($percentage / 100), 2);
                    $financedAmount = round($total - $initialAmount, 2);
                    $paymentData['amount'] = $initialAmount;
                    $paymentData['cashea_initial_percentage'] = $percentage;
                    $paymentData['cashea_financed_amount'] = $financedAmount;
                }

                Payment::create($paymentData);
            }

            return $order;
        });

        // Una nota de entrega no es documento fiscal: no entra al libro ni a la cola de
        // emisión hasta que se convierta en factura (DeliveryNoteController).
        if ($order->is_delivery_note) {
            return redirect()->route('pos.index')
                ->with('success', "Nota de entrega {$order->delivery_note_number} registrada. Queda pendiente de facturar.");
        }

        FiscalIntegrityService::signFinalOrder($order);
        FiscalLedgerService::recordSale($order);
        FiscalEmissionService::enqueue($order); // no hace nada si no hay medio fiscal configurado

        return redirect()->route('pos.index')->with('success', 'Venta registrada correctamente.');
    }

    public function ticket(Order $order)
    {
        $order->load(['items.product', 'items.serials', 'items.rmaCases', 'salesLocation', 'user', 'customerParty', 'fiscalDocument']);
        $fiscalPayload = FiscalPayloadBuilder::build($order);

        return view('pos.ticket', compact('order', 'fiscalPayload'));
    }

    /**
     * Admin y supervisor pueden cambiar el precio de cualquier línea; el resto solo
     * en productos marcados con "Cambio de precio permitido".
     */
    private function canChangePrice(): bool
    {
        $user = Auth::user();

        return $user !== null && $user->hasAnyRole(['admin', 'supervisor']);
    }

    private function generateDeliveryNoteNumber(): string
    {
        return 'NE-' . now()->format('Ymd') . '-' . strtoupper(uniqid());
    }

    private function generateOrderNumber(): string
    {
        return 'V-' . now()->format('Ymd') . '-' . strtoupper(uniqid());
    }
}
