<?php

namespace App\Services;

use App\Models\FiscalLedger;
use App\Models\Product;
use App\Models\SupplierInvoice;
use App\Models\SupplierInvoiceItem;
use App\Services\FiscalLedgerService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class PurchaseService
{
    private static function filled(array $item, string $key): bool
    {
        return isset($item[$key]) && $item[$key] !== '';
    }

    /**
     * Crea o actualiza una factura de proveedor con sus renglones y movimientos de inventario.
     */
    public static function saveInvoiceWithItems(
        array $invoiceData,
        array $itemsData,
        ?int $userId = null,
        ?SupplierInvoice $existingInvoice = null,
        ?int $warehouseId = null
    ): SupplierInvoice {
        return DB::transaction(function () use ($invoiceData, $itemsData, $userId, $existingInvoice, $warehouseId) {
            $invoice = $existingInvoice ?? new SupplierInvoice();
            $invoice->fill($invoiceData);
            $invoice->save();

            $reversedProductIds = [];
            if ($existingInvoice) {
                $invoice->items()->delete();
                $reversedProductIds = InventoryService::reversePurchaseEntries($invoice, $userId);
            }

            $itemsCollection = collect();

            foreach ($itemsData as $item) {
                $productId = Arr::get($item, 'product_id');
                $quantity = (float) Arr::get($item, 'quantity', 0);
                $unitCost = (float) Arr::get($item, 'unit_cost', 0);
                $taxRate = (float) Arr::get($item, 'tax_rate', 0);
                // Lo que llegue vacío se calcula; el IVA se expresa en % (16 = 16 %)
                $subtotal = self::filled($item, 'subtotal') ? (float) $item['subtotal'] : round($quantity * $unitCost, 2);
                $taxAmount = self::filled($item, 'tax_amount') ? (float) $item['tax_amount'] : round($subtotal * $taxRate / 100, 2);
                $total = self::filled($item, 'total') ? (float) $item['total'] : round($subtotal + $taxAmount, 2);
                // Piezas que trae cada unidad comprada (31 barras por kilo); 1 = sin conversión
                $factor = self::filled($item, 'unit_factor') ? (float) $item['unit_factor'] : 1.0;

                $invoiceItem = SupplierInvoiceItem::create([
                    'supplier_invoice_id' => $invoice->id,
                    'product_id' => $productId,
                    'description' => Arr::get($item, 'description'),
                    'unit' => Arr::get($item, 'unit'),
                    'unit_factor' => $factor,
                    'quantity' => $quantity,
                    'unit_cost' => $unitCost,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'subtotal' => $subtotal,
                    'total' => $total,
                    'metadata' => Arr::get($item, 'metadata', []),
                ]);

                $itemsCollection->push($invoiceItem);

                if ($productId) {
                    // El inventario valora en USD: un costo en Bs se convierte con la tasa de emisión
                    $stockUnitCost = ($invoice->currency === 'VES' && (float) $invoice->bcv_rate_at_issue > 0)
                        ? $unitCost / (float) $invoice->bcv_rate_at_issue
                        : $unitCost;
                    // ...y por la unidad de venta: costo por pieza = costo por unidad comprada / piezas
                    $stockUnitCost = $stockUnitCost / $factor;
                    $product = Product::find($productId);
                    if ($product && $factor != 1.0 && !$product->purchase_unit_factor) {
                        $product->forceFill(['purchase_unit' => $invoiceItem->unit, 'purchase_unit_factor' => $factor])->save();
                    }
                    if ($product && $product->is_stock_tracked) {
                        InventoryService::recordPurchaseEntry(
                            product: $product,
                            quantity: $quantity * $factor,
                            unitCost: $stockUnitCost,
                            invoice: $invoice,
                            userId: $userId,
                            unitOverride: $factor != 1.0 ? ($product->default_unit ?: null) : $invoiceItem->unit,
                            warehouseId: $warehouseId,
                        );
                    }
                }
            }

            InventoryService::assertPurchaseEditFits($reversedProductIds);

            $invoice->setRelation('items', $itemsCollection);
            $invoice->recalculateTotals();
            $invoice->save();

            \App\Services\InvoiceOcr\SupplierInvoiceMatcher::learnAliasesFromInvoice($invoice);

            // Compra según soporte: solo la factura entra al libro de compras fiscal.
            // El inventario entró siempre; con ticket o sin papel queda en la lista de sin soporte,
            // y con nota de entrega del proveedor espera su factura.
            if (($invoice->support_type ?? 'factura') === 'factura') {
                FiscalLedgerService::recordPurchase($invoice);
            } else {
                // Si al editar cambió el soporte, el asiento anterior del libro se retira.
                FiscalLedger::where('related_type', SupplierInvoice::class)
                    ->where('related_id', $invoice->id)
                    ->each(function (FiscalLedger $entry) {
                        $entry->delete();
                    });
                FiscalIntegrityService::recalculateLedgerChainFrom();
            }

            return $invoice;
        });
    }
}
