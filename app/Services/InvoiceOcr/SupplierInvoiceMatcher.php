<?php

namespace App\Services\InvoiceOcr;

use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierProductAlias;
use Illuminate\Support\Str;

/**
 * Cruza el resultado crudo del OCR/PDF contra los datos propios de la tienda:
 *  - Emparejamiento de proveedor (RIF -> teléfono -> nombre).
 *  - Detección de duplicados y aviso de actualización Nota de entrega -> Factura fiscal.
 *  - Emparejamiento de ítems (alias aprendidos -> SKU/código de barras -> búsqueda difusa).
 *  - Aprendizaje automático de alias al guardar una factura.
 */
class SupplierInvoiceMatcher
{
    public static function enrich(array $extracted): array
    {
        $matchedSupplier = self::matchSupplier(
            (array) ($extracted['rifs_detected'] ?? []),
            (array) ($extracted['phones_detected'] ?? []),
        );

        $supplierId = $matchedSupplier?->id;
        $invoiceNumber = trim((string) ($extracted['invoice_number'] ?? ''));
        $duplicate = null;

        if ($invoiceNumber !== '') {
            $dupQuery = SupplierInvoice::with('supplier.party')
                ->whereRaw('LOWER(invoice_number) = ?', [mb_strtolower($invoiceNumber)]);
            if ($supplierId) {
                $dupQuery->where('supplier_id', $supplierId);
            }
            $existing = $dupQuery->latest('id')->first();
            if ($existing) {
                $isUpgrade = ($existing->support_type ?? 'factura') !== 'factura'
                    && ($extracted['support_type'] ?? 'factura') === 'factura';
                $duplicate = [
                    'id' => $existing->id,
                    'supplier_id' => $existing->supplier_id,
                    'supplier_name' => $existing->supplier?->party?->name ?? ('Proveedor #' . $existing->supplier_id),
                    'invoice_number' => $existing->invoice_number,
                    'support_type' => $existing->support_type ?? 'factura',
                    'date' => optional($existing->date)->format('Y-m-d'),
                    'total_amount' => (float) $existing->total_amount,
                    'is_note_upgrade' => $isUpgrade,
                    'edit_url' => route('supplier-invoices.edit', $existing),
                    'show_url' => route('supplier-invoices.show', $existing),
                ];
            }
        }

        $aliases = $supplierId
            ? SupplierProductAlias::with('product')
                ->where('supplier_id', $supplierId)
                ->orderByDesc('times_used')
                ->get()
            : collect();

        $activeProducts = Product::query()
            ->where('is_active', true)
            ->where(function ($q) {
                $q->whereNotNull('parent_product_id')->orWhereDoesntHave('variants');
            })
            ->get(['id', 'name', 'sku', 'default_unit', 'purchase_unit', 'purchase_unit_factor', 'tax_rate', 'cost']);

        $productsBySku = $activeProducts
            ->filter(fn (Product $p) => filled($p->sku))
            ->keyBy(fn (Product $p) => strtoupper(trim((string) $p->sku)));

        $barcodesMap = ProductBarcode::query()
            ->whereIn('product_id', $activeProducts->pluck('id'))
            ->pluck('product_id', 'barcode');
        $productsById = $activeProducts->keyBy('id');

        $enrichedItems = [];
        foreach ((array) ($extracted['items'] ?? []) as $item) {
            $code = isset($item['supplier_code']) && trim((string) $item['supplier_code']) !== ''
                ? strtoupper(trim((string) $item['supplier_code']))
                : null;
            $desc = trim((string) ($item['description'] ?? ''));
            $normDesc = SupplierProductAlias::normalizeDescription($desc);
            $packHint = isset($item['pack_size_hint']) && (int) $item['pack_size_hint'] > 1
                ? (int) $item['pack_size_hint']
                : null;

            $match = self::matchItem($code, $normDesc, $aliases, $productsBySku, $barcodesMap, $productsById, $activeProducts, $packHint);

            $fullDesc = $code !== null && $desc !== '' && !str_starts_with(strtoupper($desc), $code . ' ')
                ? $code . ' ' . $desc
                : ($desc !== '' ? $desc : ($code ?? ''));

            $status = $match['status'];
            if (empty($item['math_ok']) || !empty($item['warning'])) {
                $status = 'yellow';
            }

            $enrichedItems[] = array_merge($item, [
                'full_description' => $fullDesc,
                'match_status' => $status, // green | yellow | blue
                'match_source' => $match['source'], // alias | sku_barcode | fuzzy | new
                'product_id' => $match['product']?->id,
                'product_label' => $match['product']
                    ? ($match['product']->name . ($match['product']->sku ? ' (' . $match['product']->sku . ')' : ''))
                    : null,
                'suggested_unit' => $match['unit'],
                'suggested_unit_factor' => $match['unit_factor'],
            ]);
        }

        $extracted['items'] = $enrichedItems;

        return [
            'supplier_match' => $matchedSupplier ? [
                'id' => $matchedSupplier->id,
                'name' => $matchedSupplier->party?->name ?? ('Proveedor #' . $matchedSupplier->id),
                'document_number' => $matchedSupplier->party?->document_number,
                'phone' => $matchedSupplier->party?->phone,
            ] : null,
            'duplicate_invoice' => $duplicate,
            'extracted' => $extracted,
        ];
    }

    /**
     * Memoriza los emparejamientos proveedor + código/descripción -> producto + unit_factor
     * al guardar una factura, para que las próximas facturas del mismo proveedor entren solas.
     */
    public static function learnAliasesFromInvoice(SupplierInvoice $invoice): void
    {
        if (!$invoice->supplier_id) {
            return;
        }

        $items = $invoice->relationLoaded('items') ? $invoice->items : $invoice->items()->get();

        foreach ($items as $item) {
            if (!$item->product_id || !filled($item->description)) {
                continue;
            }

            [$code, $normDesc] = SupplierProductAlias::splitCodeAndNormalize($item->description);
            if ($code === null && $normDesc === '') {
                continue;
            }

            $existing = null;
            if ($code !== null) {
                $existing = SupplierProductAlias::where('supplier_id', $invoice->supplier_id)
                    ->where('supplier_code', $code)
                    ->first();
            }
            if (!$existing && $normDesc !== '') {
                $existing = SupplierProductAlias::where('supplier_id', $invoice->supplier_id)
                    ->where('supplier_description_norm', $normDesc)
                    ->first();
            }

            $factor = (float) ($item->unit_factor ?: 1.0);
            if ($existing) {
                $existing->fill([
                    'supplier_code' => $code ?? $existing->supplier_code,
                    'supplier_description_norm' => $normDesc !== '' ? $normDesc : $existing->supplier_description_norm,
                    'product_id' => $item->product_id,
                    'unit' => $item->unit ?: $existing->unit,
                    'unit_factor' => $factor > 0 ? $factor : 1.0,
                ]);
                $existing->times_used = (int) $existing->times_used + 1;
                $existing->save();
            } else {
                SupplierProductAlias::create([
                    'supplier_id' => $invoice->supplier_id,
                    'supplier_code' => $code,
                    'supplier_description_norm' => $normDesc !== '' ? $normDesc : (string) $code,
                    'product_id' => $item->product_id,
                    'unit' => $item->unit,
                    'unit_factor' => $factor > 0 ? $factor : 1.0,
                    'times_used' => 1,
                ]);
            }
        }
    }

    private static function matchSupplier(array $rifs, array $phones): ?Supplier
    {
        $suppliers = Supplier::with('party')
            ->whereHas('party', fn ($q) => $q->where('is_active', true))
            ->get();
        if ($suppliers->isEmpty()) {
            return null;
        }

        $normRifs = collect($rifs)
            ->map(fn ($r) => strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) $r) ?? ''))
            ->filter()
            ->values();

        if ($normRifs->isNotEmpty()) {
            foreach ($suppliers as $supplier) {
                $doc = strtoupper(preg_replace('/[^A-Z0-9]/i', '', (string) ($supplier->party?->document_number ?? '')) ?? '');
                if ($doc !== '' && $normRifs->contains($doc)) {
                    return $supplier;
                }
            }
        }

        $normPhones = collect($phones)
            ->map(fn ($p) => ltrim(preg_replace('/\D/', '', (string) $p) ?? '', '0'))
            ->filter(fn ($p) => strlen($p) >= 7)
            ->values();

        if ($normPhones->isNotEmpty()) {
            foreach ($suppliers as $supplier) {
                $sPhone = ltrim(preg_replace('/\D/', '', (string) ($supplier->party?->phone ?? '')) ?? '', '0');
                if ($sPhone !== '' && $normPhones->contains($sPhone)) {
                    return $supplier;
                }
            }
        }

        return null;
    }

    private static function matchItem(
        ?string $code,
        string $normDesc,
        $aliases,
        $productsBySku,
        $barcodesMap,
        $productsById,
        $activeProducts,
        ?int $packHint
    ): array {
        // 1. Alias aprendido del proveedor (por código primero, luego por descripción normalizada)
        if ($code !== null) {
            $alias = $aliases->first(fn (SupplierProductAlias $a) => $a->supplier_code !== null && strtoupper($a->supplier_code) === $code && $a->product);
            if ($alias) {
                return [
                    'status' => 'green',
                    'source' => 'alias',
                    'product' => $alias->product,
                    'unit' => $alias->unit ?: $alias->product->purchase_unit ?: $alias->product->default_unit ?: 'unidad',
                    'unit_factor' => $alias->unit_factor > 0 ? (float) $alias->unit_factor : 1.0,
                ];
            }
        }

        if ($normDesc !== '') {
            $alias = $aliases->first(fn (SupplierProductAlias $a) => $a->supplier_description_norm === $normDesc && $a->product);
            if ($alias) {
                return [
                    'status' => 'green',
                    'source' => 'alias',
                    'product' => $alias->product,
                    'unit' => $alias->unit ?: $alias->product->purchase_unit ?: $alias->product->default_unit ?: 'unidad',
                    'unit_factor' => $alias->unit_factor > 0 ? (float) $alias->unit_factor : 1.0,
                ];
            }
        }

        // 2. Coincidencia directa por SKU o código de barras
        if ($code !== null) {
            if ($productsBySku->has($code)) {
                $p = $productsBySku->get($code);

                return [
                    'status' => $packHint ? 'yellow' : 'green',
                    'source' => 'sku_barcode',
                    'product' => $p,
                    'unit' => $p->purchase_unit ?: $p->default_unit ?: 'unidad',
                    'unit_factor' => $p->purchase_unit_factor ?: 1.0,
                ];
            }
            if (isset($barcodesMap[$code]) && $productsById->has($barcodesMap[$code])) {
                $p = $productsById->get($barcodesMap[$code]);

                return [
                    'status' => $packHint ? 'yellow' : 'green',
                    'source' => 'sku_barcode',
                    'product' => $p,
                    'unit' => $p->purchase_unit ?: $p->default_unit ?: 'unidad',
                    'unit_factor' => $p->purchase_unit_factor ?: 1.0,
                ];
            }
        }

        // 3. Coincidencia aproximada por nombre (alta similitud de tokens)
        if ($normDesc !== '') {
            $tokens = array_values(array_filter(explode(' ', $normDesc), fn ($t) => strlen($t) >= 2));
            if (count($tokens) >= 2) {
                $bestProduct = null;
                $bestScore = 0.0;

                foreach ($activeProducts as $p) {
                    $pNorm = SupplierProductAlias::normalizeDescription($p->name);
                    if ($pNorm === $normDesc) {
                        return [
                            'status' => $packHint ? 'yellow' : 'green',
                            'source' => 'fuzzy',
                            'product' => $p,
                            'unit' => $p->purchase_unit ?: $p->default_unit ?: 'unidad',
                            'unit_factor' => $p->purchase_unit_factor ?: 1.0,
                        ];
                    }
                    $pTokens = array_values(array_filter(explode(' ', $pNorm), fn ($t) => strlen($t) >= 2));
                    if (empty($pTokens)) {
                        continue;
                    }
                    $shared = count(array_intersect($tokens, $pTokens));
                    $score = (2 * $shared) / (count($tokens) + count($pTokens));
                    if ($score > $bestScore) {
                        $bestScore = $score;
                        $bestProduct = $p;
                    }
                }

                if ($bestProduct && $bestScore >= 0.72) {
                    return [
                        'status' => 'yellow',
                        'source' => 'fuzzy',
                        'product' => $bestProduct,
                        'unit' => $bestProduct->purchase_unit ?: $bestProduct->default_unit ?: 'unidad',
                        'unit_factor' => $bestProduct->purchase_unit_factor ?: 1.0,
                    ];
                }
            }
        }

        return [
            'status' => 'blue',
            'source' => 'new',
            'product' => null,
            'unit' => 'unidad',
            'unit_factor' => 1.0,
        ];
    }
}
