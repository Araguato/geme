<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Product;
use App\Models\StockItem;
use App\Models\SupplierInvoiceItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Apoyo del formulario de facturas de proveedor: buscar productos al escribir y crear
 * uno nuevo en el momento si todavía no existe.
 */
class SupplierInvoiceProductController extends Controller
{
    public function search(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        $query = Product::query()
            ->with('barcodes')
            ->where('is_active', true)
            // Un producto con variantes se compra por variante, no por el padre
            ->where(function ($q) {
                $q->whereNotNull('parent_product_id')->orWhereDoesntHave('variants');
            })
            ->orderBy('name');

        if ($term !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term) . '%';
            $query->where(function ($q) use ($like) {
                $q->where('name', 'like', $like)
                    ->orWhere('sku', 'like', $like)
                    ->orWhereHas('barcodes', fn ($b) => $b->where('barcode', 'like', $like));
            });
        }

        $products = $query->limit(20)->get();
        $currency = strtoupper((string) $request->query('currency', 'USD')) ?: 'USD';
        $hints = $this->costHints($products->pluck('id')->all(), $currency);

        return response()->json([
            'products' => $products->map(fn (Product $p) => $this->payload($p, $hints[$p->id] ?? []))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->merge([
            'sku' => is_string($request->input('sku')) && trim($request->input('sku')) !== '' ? trim($request->input('sku')) : null,
            'barcode' => is_string($request->input('barcode')) && trim($request->input('barcode')) !== '' ? trim($request->input('barcode')) : null,
        ]);

        $data = $request->validate([
            'name' => 'required|string|max:255',
            'category_id' => 'required|exists:categories,id',
            'sku' => 'nullable|string|max:50|unique:products,sku',
            'barcode' => 'nullable|string|max:50|unique:product_barcodes,barcode',
            'default_unit' => 'nullable|string|max:20',
            'cost' => 'nullable|numeric|min:0',
            'price' => 'nullable|numeric|min:0',
            'tax_rate' => 'nullable|numeric|min:0|max:100',
            'is_stock_tracked' => 'nullable|boolean',
        ], [
            'name.required' => 'Escribe el nombre del producto.',
            'category_id.required' => 'Elige una categoría.',
            'sku.unique' => 'Ya existe un producto con ese SKU.',
            'barcode.unique' => 'Ya existe un producto con ese código de barras.',
        ]);

        $name = trim($data['name']);

        $existing = Product::with('barcodes')->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
        if ($existing) {
            return response()->json([
                'message' => 'Ya existe un producto con ese nombre.',
                'errors' => ['name' => ["Ya existe «{$existing->name}»: búscalo en la lista en lugar de crearlo otra vez."]],
                'existing' => $this->payload($existing),
            ], 422);
        }

        $cost = (float) ($data['cost'] ?? 0);
        $barcode = $data['barcode'] ?? null;

        $product = DB::transaction(function () use ($data, $name, $cost, $barcode, $request) {
            $product = Product::create([
                'name' => $name,
                'category_id' => $data['category_id'],
                'sku' => $data['sku'] ?? null,
                'default_unit' => $data['default_unit'] ?? null,
                'cost' => $cost,
                // Sin precio de venta indicado se usa el costo: debe revisarse en Productos
                'price' => isset($data['price']) ? (float) $data['price'] : $cost,
                'tax_rate' => (float) ($data['tax_rate'] ?? 0),
                'is_active' => true,
                // Por defecto controla inventario, para que la compra sume stock
                'is_stock_tracked' => $request->boolean('is_stock_tracked', true),
                'is_prepared' => false,
                'is_raw_material' => false,
                'is_service' => false,
                'is_tax_inclusive' => true,
                'is_price_change_allowed' => false,
            ]);

            if ($barcode !== null) {
                $product->barcodes()->create([
                    'barcode' => $barcode,
                    'multiplier' => 1,
                ]);
            }

            return $product->load('barcodes');
        });

        AuditLog::create([
            'user_id' => $request->user()?->id,
            'action' => 'product_created_from_supplier_invoice',
            'entity_type' => 'Product',
            'entity_id' => $product->id,
            'description' => "Creó el producto «{$product->name}» desde una factura de proveedor",
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
        ]);

        return response()->json(['product' => $this->payload($product), 'price_from_cost' => !isset($data['price'])], 201);
    }

    /**
     * Costo sugerido por producto para el renglón: última compra (en la misma moneda de la
     * factura) → costo del producto → costo promedio del inventario. Los dos últimos están
     * en USD, así que solo se ofrecen en facturas en USD. El precio de venta nunca se usa
     * como costo: se devuelve aparte como referencia.
     *
     * @param  array<int, int>  $ids
     * @return array<int, array{suggested_cost: float|null, cost_source: string|null}>
     */
    private function costHints(array $ids, string $currency): array
    {
        if (empty($ids)) {
            return [];
        }

        $lastIds = SupplierInvoiceItem::query()
            ->join('supplier_invoices', 'supplier_invoices.id', '=', 'supplier_invoice_items.supplier_invoice_id')
            ->whereIn('supplier_invoice_items.product_id', $ids)
            ->where('supplier_invoices.currency', $currency)
            ->where('supplier_invoice_items.unit_cost', '>', 0)
            ->groupBy('supplier_invoice_items.product_id')
            ->selectRaw('MAX(supplier_invoice_items.id) as id')
            ->pluck('id');

        $last = SupplierInvoiceItem::whereIn('id', $lastIds)->pluck('unit_cost', 'product_id');

        $avg = $currency === 'USD'
            ? StockItem::whereIn('product_id', $ids)->where('quantity', '>', 0)->where('average_cost', '>', 0)
                ->selectRaw('product_id, SUM(quantity * average_cost) / SUM(quantity) as avg_cost')
                ->groupBy('product_id')
                ->pluck('avg_cost', 'product_id')
            : collect();

        $products = Product::whereIn('id', $ids)->pluck('cost', 'id');
        // Costo del producto y promedio están por pieza; la factura se escribe por unidad comprada
        $factors = Product::whereIn('id', $ids)->pluck('purchase_unit_factor', 'id');
        $perPurchaseUnit = fn ($id, $value) => round((float) $value * max(1.0, (float) ($factors[$id] ?? 1)), 6);

        $out = [];
        foreach ($ids as $id) {
            if ((float) ($last[$id] ?? 0) > 0) {
                $out[$id] = ['suggested_cost' => round((float) $last[$id], 6), 'cost_source' => 'última compra'];
            } elseif ($currency === 'USD' && (float) ($products[$id] ?? 0) > 0) {
                $out[$id] = ['suggested_cost' => $perPurchaseUnit($id, $products[$id]), 'cost_source' => 'costo del producto'];
            } elseif ((float) ($avg[$id] ?? 0) > 0) {
                $out[$id] = ['suggested_cost' => $perPurchaseUnit($id, $avg[$id]), 'cost_source' => 'costo promedio'];
            } else {
                $out[$id] = ['suggested_cost' => null, 'cost_source' => null];
            }
        }

        return $out;
    }

    private function payload(Product $p, array $hint = []): array
    {
        $firstBarcode = $p->relationLoaded('barcodes') ? $p->barcodes->first()?->barcode : $p->barcodes()->value('barcode');

        return [
            'id' => $p->id,
            'name' => $p->name,
            'sku' => $p->sku,
            'barcode' => $firstBarcode,
            'default_unit' => $p->default_unit,
            'purchase_unit' => $p->purchase_unit,
            'purchase_unit_factor' => $p->purchase_unit_factor !== null ? (float) $p->purchase_unit_factor : null,
            'cost' => $p->cost !== null ? (float) $p->cost : null,
            'tax_rate' => $p->tax_rate !== null ? (float) $p->tax_rate : null,
            'is_stock_tracked' => (bool) $p->is_stock_tracked,
            'price' => $p->price !== null ? (float) $p->price : null,
            // Con sugerencia calculada (aunque sea «ninguna») manda esa; sin ella, el costo del producto
            'suggested_cost' => array_key_exists('suggested_cost', $hint) ? $hint['suggested_cost'] : ((float) $p->cost > 0 ? (float) $p->cost : null),
            'cost_source' => array_key_exists('cost_source', $hint) ? $hint['cost_source'] : ((float) $p->cost > 0 ? 'costo del producto' : null),
        ];
    }
}
