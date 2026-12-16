<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\Warehouse;
use App\Services\ExchangeRateService;
use App\Services\PurchaseService;
use Illuminate\Http\Request;

class SupplierInvoiceController extends Controller
{
    /** Alícuotas de IVA en Venezuela; 16 % es la general y la que se propone por defecto. */
    public const TAX_OPTIONS = [
        '16' => '16 % · General',
        '8' => '8 % · Reducida',
        '31' => '31 % · General + adicional',
        '0' => '0 % · Exento',
    ];
    public const DEFAULT_TAX_RATE = 16;

    public function index(Request $request)
    {
        $suppliers = Supplier::with('party')->orderByDesc('id')->get();

        $query = SupplierInvoice::with('supplier.party')->orderByDesc('date')->orderByDesc('id');

        if ($request->filled('supplier_id')) {
            $query->where('supplier_id', $request->integer('supplier_id'));
        }

        $invoices = $query->paginate(25)->withQueryString();

        $bcvRate = (float) Setting::get('bcv_rate', 0);

        return view('admin.suppliers.invoices.index', compact('invoices', 'suppliers', 'bcvRate'));
    }

    public function create(Request $request)
    {
        $invoice = new SupplierInvoice();
        $suppliers = Supplier::with('party')->orderByDesc('id')->get();
        $selectedSupplierId = $request->integer('supplier_id');
        $bcvRate = (float) Setting::get('bcv_rate', 0);
        $prefetchedProducts = $this->prefetchProductsForForm();

        return view('admin.suppliers.invoices.form', [
            'invoice' => $invoice,
            'suppliers' => $suppliers,
            'selectedSupplierId' => $selectedSupplierId,
            'bcvRate' => $bcvRate,
            'prefetchedProducts' => $prefetchedProducts,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'unitOptions' => $this->unitOptions(),
            'taxOptions' => self::TAX_OPTIONS,
            'rateHistory' => $this->rateHistory(),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request)
    {
        [$invoiceData, $itemsData] = $this->validateData($request);

        $invoice = PurchaseService::saveInvoiceWithItems(
            invoiceData: $invoiceData,
            itemsData: $itemsData,
            userId: $request->user()?->id,
            warehouseId: $request->integer('warehouse_id') ?: null,
        );

        return redirect()->route('supplier-invoices.show', $invoice)
            ->with('status', 'Factura registrada correctamente.');
    }

    public function edit(SupplierInvoice $supplierInvoice)
    {
        $suppliers = Supplier::with('party')->orderByDesc('id')->get();
        $bcvRate = (float) Setting::get('bcv_rate', 0);

        $supplierInvoice->loadMissing(['items.product']);
        $prefetchedProducts = $this->prefetchProductsForForm($supplierInvoice);

        return view('admin.suppliers.invoices.form', [
            'invoice' => $supplierInvoice,
            'suppliers' => $suppliers,
            'selectedSupplierId' => $supplierInvoice->supplier_id,
            'bcvRate' => $bcvRate,
            'prefetchedProducts' => $prefetchedProducts,
            'warehouses' => Warehouse::where('is_active', true)->orderBy('name')->get(),
            'categories' => Category::orderBy('name')->get(['id', 'name']),
            'unitOptions' => $this->unitOptions(),
            'taxOptions' => self::TAX_OPTIONS,
            'rateHistory' => $this->rateHistory(),
            // Al editar se mantiene el depósito donde entró la mercancía
            'selectedWarehouseId' => StockMovement::where('reference_type', 'supplier_invoice')
                ->where('reference_id', $supplierInvoice->id)
                ->where('type', 'in')
                ->latest('id')
                ->value('warehouse_id'),
            'mode' => 'edit',
        ]);
    }

    public function update(Request $request, SupplierInvoice $supplierInvoice)
    {
        [$invoiceData, $itemsData] = $this->validateData($request);

        $invoice = PurchaseService::saveInvoiceWithItems(
            invoiceData: $invoiceData,
            itemsData: $itemsData,
            userId: $request->user()?->id,
            existingInvoice: $supplierInvoice,
            warehouseId: $request->integer('warehouse_id') ?: null,
        );

        return redirect()->route('supplier-invoices.show', $invoice)
            ->with('status', 'Factura actualizada correctamente.');
    }

    public function show(SupplierInvoice $supplierInvoice)
    {
        $supplierInvoice->load(['supplier.party', 'payments', 'items.product']);
        $bcvRate = (float) Setting::get('bcv_rate', 0);

        return view('admin.suppliers.invoices.show', [
            'invoice' => $supplierInvoice,
            'bcvRate' => $bcvRate,
            'rateHistory' => $this->rateHistory(),
        ]);
    }

    /** Tasas BCV guardadas por fecha (Y-m-d => Bs/USD), para sugerir la de la fecha de emisión. */
    protected function rateHistory(): array
    {
        return \App\Models\ExchangeRate::query()
            ->orderByDesc('rate_date')->limit(730)->get(['rate_date', 'bs_per_usd'])
            ->mapWithKeys(fn ($r) => [$r->rate_date->toDateString() => (float) $r->bs_per_usd])
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    protected function unitOptions(): array
    {
        $units = Unit::where('is_active', true)->orderBy('category')->orderBy('name')->get();

        if ($units->isEmpty()) {
            return [
                ['value' => 'unidad', 'label' => 'Unidad'],
                ['value' => 'kg', 'label' => 'Kilogramo (kg)'],
                ['value' => 'g', 'label' => 'Gramo (g)'],
                ['value' => 'l', 'label' => 'Litro (l)'],
                ['value' => 'ml', 'label' => 'Mililitro (ml)'],
            ];
        }

        return $units->map(fn (Unit $u) => [
            'value' => $u->legacy_value,
            'label' => $u->name . ' (' . strtolower($u->code) . ')',
        ])->values()->all();
    }

    protected function validateData(Request $request): array
    {
        $bcvRate = (float) Setting::get('bcv_rate', 0);

        $data = $request->validate([
            'supplier_id' => 'required|exists:suppliers,id',
            'invoice_number' => 'nullable|string|max:100',
            'control_number' => 'nullable|string|max:100',
            'doc_type' => 'nullable|in:FC,ND,NC',
            'affected_document' => 'nullable|string|max:100',
            'support_type' => 'nullable|in:factura,nota_entrega,ticket,sin_soporte',
            'date' => 'required|date',
            'due_date' => 'nullable|date',
            'currency' => 'required|string|max:10',
            'amount_usd' => 'nullable|numeric|min:0',
            'amount_bs' => 'nullable|numeric|min:0',
            'bcv_rate_at_issue' => 'nullable|numeric|min:0',
            'currency_rate_source' => 'nullable|string|max:100',
            'status' => 'nullable|string|max:20',
            'notes' => 'nullable|string',
            'withholding_amount' => 'nullable|numeric|min:0',
            'warehouse_id' => 'nullable|exists:warehouses,id',
            'items' => 'required|array|min:1',
            'items.*.product_id' => 'nullable|exists:products,id',
            'items.*.description' => 'nullable|string|max:255',
            'items.*.unit' => 'nullable|string|max:20',
            'items.*.unit_factor' => 'nullable|numeric|gt:0',
            'items.*.quantity' => 'required|numeric|min:0.0001',
            'items.*.unit_cost' => 'required|numeric|gt:0',
            'items.*.tax_rate' => 'nullable|numeric|min:0',
            'items.*.tax_amount' => 'nullable|numeric|min:0',
            'items.*.subtotal' => 'nullable|numeric|min:0',
            'items.*.total' => 'nullable|numeric|min:0',
        ]);

        // Normalizar montos según moneda y tasa de la FECHA DE EMISIÓN (no la fecha de registro)
        $issueDate = \Carbon\Carbon::parse($data['date'])->toDateString();
        $today = now()->toDateString();
        $providedRate = isset($data['bcv_rate_at_issue']) && $data['bcv_rate_at_issue'] !== ''
            ? (float) $data['bcv_rate_at_issue']
            : 0.0;

        if ($providedRate > 0) {
            $data['bcv_rate_at_issue'] = $providedRate;
        } else {
            $historicalRecord = ExchangeRateService::getRecordForDate($issueDate);
            if ($historicalRecord) {
                $data['bcv_rate_at_issue'] = (float) $historicalRecord->bs_per_usd;
            } elseif ($data['currency'] === 'VES' && $issueDate < $today) {
                // No sustituir silenciosamente una factura/ND en Bs de fecha pasada con la tasa de hoy
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'bcv_rate_at_issue' => "No hay tasa BCV registrada para la fecha de emisión ({$issueDate}). Indícala manualmente o importa el histórico en Configuración → Tasa BCV.",
                ]);
            } else {
                $data['bcv_rate_at_issue'] = $bcvRate;
            }
        }

        if ($data['currency'] === 'VES' && (float) $data['bcv_rate_at_issue'] <= 0) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'bcv_rate_at_issue' => 'Una factura en Bs necesita la tasa BCV de la fecha de emisión.',
            ]);
        }

        $amountUsd = (float) ($data['amount_usd'] ?? 0);
        $amountBs = (float) ($data['amount_bs'] ?? 0);

        if ($data['currency'] === 'USD') {
            $data['amount_usd'] = $amountUsd;
            $data['amount_bs'] = $amountBs > 0 ? $amountBs : null;
        } else {
            // Moneda base Bs: si no viene amount_usd, lo calculamos
            if ($amountBs > 0 && $data['bcv_rate_at_issue'] > 0 && $amountUsd == 0) {
                $amountUsd = $amountBs / $data['bcv_rate_at_issue'];
            }
            $data['amount_usd'] = $amountUsd;
            $data['amount_bs'] = $amountBs > 0 ? $amountBs : null;
        }

        $data['status'] = ($data['status'] ?? null) ?: 'pendiente';
        $data['doc_type'] = ($data['doc_type'] ?? null) ?: 'FC';
        $data['support_type'] = $data['support_type'] ?? 'factura';
        $data['withholding_amount'] = $data['withholding_amount'] ?? 0;

        $items = $data['items'];
        unset($data['items'], $data['warehouse_id']);

        return [$data, $items];
    }

    protected function prefetchProductsForForm(?SupplierInvoice $invoice = null)
    {
        $productIds = collect(old('items', []))
            ->pluck('product_id')
            ->filter()
            ->map(fn ($id) => (int) $id);

        if ($invoice?->exists) {
            $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();
            $productIds = $productIds->merge(
                $items->pluck('product_id')->filter()->map(fn ($id) => (int) $id)
            );
        }

        $ids = $productIds->unique()->values();

        $columns = [
            'id',
            'name',
            'sku',
            'default_unit',
            'is_stock_tracked',
            'is_prepared',
            'is_raw_material',
        ];

        if ($ids->isEmpty()) {
            return collect();
        }

        return Product::whereIn('id', $ids)
            ->orderBy('name')
            ->get($columns)
            ->keyBy('id');
    }
}
