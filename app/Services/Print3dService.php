<?php

namespace App\Services;

use App\Models\Location;
use App\Models\Print3dPrinter;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\InventoryBook\MovementClassifier;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use ZipArchive;

class Print3dService
{
    public const ELECTRICITY_MODES = ['monthly', 'kwh', 'none'];

    public static function enabled(): bool
    {
        return (int) Setting::get('print3d_enabled', '0') === 1;
    }

    public function isEnabled(): bool
    {
        return self::enabled();
    }

    public function getConfig(): array
    {
        $mode = (string) Setting::get('print3d_electricity_mode', 'monthly');
        if (!in_array($mode, self::ELECTRICITY_MODES, true)) {
            $mode = 'monthly';
        }

        return [
            'enabled' => $this->isEnabled(),
            'electricity_mode' => $mode,
            'monthly_electricity_usd' => (float) Setting::get('print3d_monthly_electricity_usd', '25'),
            'monthly_print_hours' => max(1.0, (float) Setting::get('print3d_monthly_print_hours', '200')),
            'kwh_price_usd' => (float) Setting::get('print3d_kwh_price_usd', '0.15'),
            'prep_hourly_rate' => (float) Setting::get('print3d_prep_hourly_rate', '4'),
            'post_hourly_rate' => (float) Setting::get('print3d_post_hourly_rate', '4'),
            'default_failure_percent' => (float) Setting::get('print3d_default_failure_percent', '12'),
            'default_markup_percent' => (float) Setting::get('print3d_default_markup_percent', '50'),
            'default_packaging_usd' => (float) Setting::get('print3d_default_packaging_usd', '0'),
            'whatsapp_header' => (string) Setting::get('print3d_whatsapp_header', 'Cotización de Impresión 3D'),
        ];
    }

    public function saveConfig(array $data): void
    {
        $mode = in_array($data['electricity_mode'] ?? 'monthly', self::ELECTRICITY_MODES, true)
            ? $data['electricity_mode']
            : 'monthly';

        Setting::set('print3d_enabled', !empty($data['enabled']) ? '1' : '0');
        Setting::set('print3d_electricity_mode', $mode);
        Setting::set('print3d_monthly_electricity_usd', (string) max(0, (float) ($data['monthly_electricity_usd'] ?? 0)));
        Setting::set('print3d_monthly_print_hours', (string) max(1, (float) ($data['monthly_print_hours'] ?? 200)));
        Setting::set('print3d_kwh_price_usd', (string) max(0, (float) ($data['kwh_price_usd'] ?? 0)));
        Setting::set('print3d_prep_hourly_rate', (string) max(0, (float) ($data['prep_hourly_rate'] ?? 0)));
        Setting::set('print3d_post_hourly_rate', (string) max(0, (float) ($data['post_hourly_rate'] ?? 0)));
        Setting::set('print3d_default_failure_percent', (string) min(100, max(0, (float) ($data['default_failure_percent'] ?? 12))));
        Setting::set('print3d_default_markup_percent', (string) max(0, (float) ($data['default_markup_percent'] ?? 50)));
        Setting::set('print3d_default_packaging_usd', (string) max(0, (float) ($data['default_packaging_usd'] ?? 0)));
        Setting::set('print3d_whatsapp_header', trim((string) ($data['whatsapp_header'] ?? 'Cotización de Impresión 3D')) ?: 'Cotización de Impresión 3D');
    }

    /**
     * Insumos disponibles del inventario (filamentos, resinas y accesorios) con su
     * costo real por gramo/ml y existencia disponible en gramos/ml y en unidad de stock.
     */
    public function inventoryMaterials(): Collection
    {
        return Product::where('is_active', true)
            ->where('is_service', false)
            ->where(function ($q) {
                $q->where('is_raw_material', true)
                    ->orWhere('is_stock_tracked', true);
            })
            ->with(['stockUnit', 'stockItems'])
            ->orderByDesc('is_raw_material')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product) => $this->describeMaterial($product));
    }

    public function describeMaterial(Product $product): array
    {
        $product->loadMissing(['stockUnit', 'stockItems']);

        $unitCode = strtoupper(trim((string) ($product->stockUnit?->code ?? $product->default_unit ?? 'G')));
        [$gramsPerUnit, $measureLabel] = $this->resolveMassConversion($unitCode);

        $totalStockQty = round((float) $product->stockItems->sum('quantity'), 4);
        $weightedValue = $product->stockItems->sum(fn (StockItem $row) => max(0, (float) $row->quantity) * (float) $row->average_cost);
        $positiveQty = $product->stockItems->sum(fn (StockItem $row) => max(0, (float) $row->quantity));

        $unitCost = ($positiveQty > 0 && $weightedValue > 0)
            ? round($weightedValue / $positiveQty, 6)
            : (float) ($product->cost ?? 0);

        $costPerGram = $gramsPerUnit > 0 ? round($unitCost / $gramsPerUnit, 6) : 0.0;

        return [
            'id' => $product->id,
            'name' => $product->name,
            'sku' => $product->sku,
            'is_raw_material' => (bool) $product->is_raw_material,
            'unit_code' => $unitCode ?: 'UND',
            'measure_label' => $measureLabel,
            'grams_per_stock_unit' => $gramsPerUnit,
            'stock_qty' => $totalStockQty,
            'stock_grams' => round($totalStockQty * $gramsPerUnit, 2),
            'unit_cost' => round($unitCost, 4),
            'cost_per_gram' => $costPerGram,
        ];
    }

    /**
     * Convierte el código de unidad del producto en gramos/ml por 1 unidad de stock.
     *
     * @return array{0:float,1:string}
     */
    public function resolveMassConversion(string $unitCode): array
    {
        return match (strtoupper(trim($unitCode))) {
            'G', 'GR', 'GRAMO', 'GRAMOS' => [1.0, 'g'],
            'KG', 'KILO', 'KILOGRAMO', 'KILOGRAMOS' => [1000.0, 'g'],
            'ML', 'MILILITRO', 'MILILITROS' => [1.0, 'ml'],
            'L', 'LT', 'LITRO', 'LITROS' => [1000.0, 'ml'],
            default => [1000.0, 'g'], // bobina / botella de 1 kg o 1 L por defecto si se carga en UND
        };
    }

    /**
     * Calcula el desglose completo de costos y precio sugerido (en USD y Bs BCV).
     */
    public function calculate(array $input, ?Print3dPrinter $printer = null, ?array $configOverride = null): array
    {
        $config = array_merge($this->getConfig(), $configOverride ?? []);

        $batchQty = max(1, (int) ($input['batch_qty'] ?? 1));
        $hours = max(0.0, (float) ($input['print_hours'] ?? 0));
        $minutes = max(0.0, (float) ($input['print_minutes'] ?? 0));
        $totalPrintHours = round($hours + ($minutes / 60.0), 4);

        $failurePercent = min(100.0, max(0.0, (float) ($input['failure_percent'] ?? ($printer?->default_failure_percent ?? $config['default_failure_percent']))));
        $markupPercent = max(0.0, (float) ($input['markup_percent'] ?? $config['default_markup_percent']));

        // 1. Filamentos / Resinas
        $materialNetCost = 0.0;
        $totalGrams = 0.0;
        $resolvedMaterials = [];

        foreach (($input['materials'] ?? []) as $row) {
            $grams = max(0.0, (float) ($row['grams'] ?? 0));
            if ($grams <= 0) {
                continue;
            }

            $productId = !empty($row['product_id']) ? (int) $row['product_id'] : null;
            $product = $productId ? Product::with(['stockUnit', 'stockItems'])->find($productId) : null;
            $meta = $product ? $this->describeMaterial($product) : null;

            $gramsPerUnit = max(0.0001, (float) ($row['grams_per_stock_unit'] ?? ($meta['grams_per_stock_unit'] ?? 1000.0)));

            // Si viene precio por bobina/kg manual se usa; si no, el del inventario
            if (isset($row['spool_price']) && $row['spool_price'] !== '' && $row['spool_price'] !== null) {
                $spoolWeight = max(1.0, (float) ($row['spool_weight_grams'] ?? 1000.0));
                $costPerGram = max(0.0, (float) $row['spool_price']) / $spoolWeight;
            } elseif (isset($row['cost_per_gram']) && $row['cost_per_gram'] !== '' && $row['cost_per_gram'] !== null) {
                $costPerGram = max(0.0, (float) $row['cost_per_gram']);
            } else {
                $costPerGram = (float) ($meta['cost_per_gram'] ?? 0.0);
            }

            $lineNet = $grams * $costPerGram;
            $materialNetCost += $lineNet;
            $totalGrams += $grams;

            $resolvedMaterials[] = [
                'product_id' => $product?->id,
                'name' => $product?->name ?? (trim((string) ($row['name'] ?? '')) ?: 'Filamento'),
                'grams' => round($grams, 2),
                'grams_with_wastage' => round($grams * (1 + $failurePercent / 100.0), 2),
                'grams_per_stock_unit' => $gramsPerUnit,
                'stock_qty_net' => round($grams / $gramsPerUnit, 4),
                'stock_qty_with_wastage' => round(($grams * (1 + $failurePercent / 100.0)) / $gramsPerUnit, 4),
                'unit_code' => $meta['unit_code'] ?? 'G',
                'cost_per_gram' => round($costPerGram, 6),
                'net_cost' => round($lineNet, 4),
            ];
        }

        $wastageCost = $materialNetCost * ($failurePercent / 100.0);
        $materialTotalCost = $materialNetCost + $wastageCost;

        // 2. Electricidad + Amortización + Mantenimiento
        $electricityMode = $input['electricity_mode'] ?? $config['electricity_mode'];
        $powerWatts = max(0.0, (float) ($input['power_watts'] ?? ($printer?->power_watts ?? 120)));

        $electricityPerHour = match ($electricityMode) {
            'monthly' => max(0.0, (float) $config['monthly_electricity_usd']) / max(1.0, (float) $config['monthly_print_hours']),
            'kwh' => ($powerWatts / 1000.0) * max(0.0, (float) $config['kwh_price_usd']),
            default => 0.0,
        };
        $electricityCost = $totalPrintHours * $electricityPerHour;

        $depreciationPerHour = $printer ? $printer->depreciationPerHour() : 0.0;
        $maintenancePerHour = $printer ? $printer->maintenancePerHour() : 0.0;
        $depreciationCost = $totalPrintHours * $depreciationPerHour;
        $maintenanceCost = $totalPrintHours * $maintenancePerHour;
        $machineTotalCost = $electricityCost + $depreciationCost + $maintenanceCost;

        // 3. Mano de obra
        $prepMinutes = max(0.0, (float) ($input['prep_minutes'] ?? 0));
        $postMinutes = max(0.0, (float) ($input['post_minutes'] ?? 0));
        $prepRate = max(0.0, (float) ($input['prep_hourly_rate'] ?? $config['prep_hourly_rate']));
        $postRate = max(0.0, (float) ($input['post_hourly_rate'] ?? $config['post_hourly_rate']));
        $prepCost = ($prepMinutes / 60.0) * $prepRate;
        $postCost = ($postMinutes / 60.0) * $postRate;
        $laborTotalCost = $prepCost + $postCost;

        // 4. Insumos adicionales, embalaje y otros
        $extrasItemsCost = 0.0;
        $resolvedExtras = [];

        foreach (($input['extras'] ?? []) as $extra) {
            $qty = max(0.0, (float) ($extra['quantity'] ?? 0));
            if ($qty <= 0) {
                continue;
            }
            $productId = !empty($extra['product_id']) ? (int) $extra['product_id'] : null;
            $product = $productId ? Product::with(['stockUnit', 'stockItems'])->find($productId) : null;
            $meta = $product ? $this->describeMaterial($product) : null;

            $unitCost = (isset($extra['unit_cost']) && $extra['unit_cost'] !== '' && $extra['unit_cost'] !== null)
                ? max(0.0, (float) $extra['unit_cost'])
                : (float) ($meta['unit_cost'] ?? 0.0);

            $lineTotal = $qty * $unitCost;
            $extrasItemsCost += $lineTotal;

            $resolvedExtras[] = [
                'product_id' => $product?->id,
                'name' => $product?->name ?? (trim((string) ($extra['name'] ?? '')) ?: 'Insumo extra'),
                'quantity' => round($qty, 4),
                'unit_code' => $meta['unit_code'] ?? 'UND',
                'unit_cost' => round($unitCost, 4),
                'total_cost' => round($lineTotal, 4),
            ];
        }

        $packagingUsd = max(0.0, (float) ($input['packaging_usd'] ?? $config['default_packaging_usd']));
        $otherUsd = max(0.0, (float) ($input['other_usd'] ?? 0));
        $extrasTotalCost = $extrasItemsCost + $packagingUsd + $otherUsd;

        // 5. Totales y precio sugerido
        $totalCost = $materialTotalCost + $machineTotalCost + $laborTotalCost + $extrasTotalCost;
        $unitCost = $totalCost / $batchQty;
        $suggestedUnitPrice = round($unitCost * (1 + ($markupPercent / 100.0)), 2);
        $suggestedTotalPrice = round($suggestedUnitPrice * $batchQty, 2);
        $profitTotal = round($suggestedTotalPrice - $totalCost, 2);

        $bcvRate = (float) (ExchangeRateService::getRateForDate(now()) ?: 0);

        return [
            'batch_qty' => $batchQty,
            'total_print_hours' => $totalPrintHours,
            'total_grams' => round($totalGrams, 2),
            'total_grams_with_wastage' => round($totalGrams * (1 + $failurePercent / 100.0), 2),
            'failure_percent' => $failurePercent,
            'markup_percent' => $markupPercent,
            'materials' => $resolvedMaterials,
            'extras' => $resolvedExtras,
            'material_net_cost' => round($materialNetCost, 4),
            'wastage_cost' => round($wastageCost, 4),
            'material_total_cost' => round($materialTotalCost, 4),
            'electricity_cost' => round($electricityCost, 4),
            'depreciation_cost' => round($depreciationCost, 4),
            'maintenance_cost' => round($maintenanceCost, 4),
            'machine_total_cost' => round($machineTotalCost, 4),
            'prep_cost' => round($prepCost, 4),
            'post_cost' => round($postCost, 4),
            'labor_total_cost' => round($laborTotalCost, 4),
            'packaging_usd' => round($packagingUsd, 4),
            'other_usd' => round($otherUsd, 4),
            'extras_total_cost' => round($extrasTotalCost, 4),
            'total_cost' => round($totalCost, 4),
            'unit_cost' => round($unitCost, 4),
            'suggested_unit_price' => $suggestedUnitPrice,
            'suggested_total_price' => $suggestedTotalPrice,
            'profit_total' => $profitTotal,
            'bcv_rate' => $bcvRate,
            'suggested_unit_price_bs' => $bcvRate > 0 ? round($suggestedUnitPrice * $bcvRate, 2) : null,
            'suggested_total_price_bs' => $bcvRate > 0 ? round($suggestedTotalPrice * $bcvRate, 2) : null,
        ];
    }

    /**
     * Guarda la cotización como producto de catálogo (is_prepared = true) y genera
     * automáticamente su receta con filamentos (+ % merma) y accesorios del inventario.
     */
    public function saveAsProductWithRecipe(array $productData, array $calc): Product
    {
        return DB::transaction(function () use ($productData, $calc) {
            $unitCost = round((float) $calc['unit_cost'], 4);
            $price = isset($productData['price']) && $productData['price'] !== '' && $productData['price'] !== null
                ? round(max(0, (float) $productData['price']), 2)
                : (float) $calc['suggested_unit_price'];
            $markup = $unitCost > 0
                ? round(max(0, (($price / $unitCost) - 1) * 100), 2)
                : (float) $calc['markup_percent'];

            $defaultWarehouseId = Warehouse::defaultId();
            $defaultLocationId = $defaultWarehouseId
                ? Location::where('warehouse_id', $defaultWarehouseId)->where('is_active', true)->orderBy('sort_order')->orderBy('id')->value('id')
                : null;

            $existingId = !empty($productData['existing_product_id']) ? (int) $productData['existing_product_id'] : null;

            if ($existingId) {
                $product = Product::findOrFail($existingId);
                $product->update([
                    'category_id' => $productData['category_id'] ?? $product->category_id,
                    'name' => $productData['name'] ?? $product->name,
                    'cost' => $unitCost,
                    'markup_percent' => $markup,
                    'price' => $price,
                    'is_prepared' => true,
                    'is_stock_tracked' => true,
                    'is_active' => true,
                ]);
            } else {
                $product = Product::create([
                    'category_id' => $productData['category_id'],
                    'name' => $productData['name'],
                    'sku' => !empty($productData['sku']) ? trim((string) $productData['sku']) : null,
                    'description' => $productData['description'] ?? null,
                    'cost' => $unitCost,
                    'markup_percent' => $markup,
                    'price' => $price,
                    'warehouse_id' => $defaultWarehouseId,
                    'location_id' => $defaultLocationId,
                    'is_prepared' => true,
                    'is_stock_tracked' => true,
                    'is_raw_material' => false,
                    'is_service' => false,
                    'is_tax_inclusive' => true,
                    'is_active' => true,
                    'show_in_catalog' => !empty($productData['show_in_catalog']),
                ]);
            }

            $recipe = Recipe::updateOrCreate(
                ['product_id' => $product->id],
                [
                    'name' => $product->name,
                    'yield_quantity' => max(1, (int) $calc['batch_qty']),
                    'yield_unit' => 'UND',
                    'notes' => sprintf(
                        'Generado desde Calculadora 3D · Tiempo: %.2f h · Filamento: %.1f g (+%.1f%% merma)',
                        $calc['total_print_hours'],
                        $calc['total_grams'],
                        $calc['failure_percent']
                    ),
                ]
            );

            $recipe->items()->delete();

            foreach ($calc['materials'] as $mat) {
                if (empty($mat['product_id']) || (float) $mat['stock_qty_net'] <= 0) {
                    continue;
                }
                $recipe->items()->create([
                    'component_product_id' => $mat['product_id'],
                    'quantity' => $mat['stock_qty_net'],
                    'unit' => $mat['unit_code'],
                    'wastage_percent' => $calc['failure_percent'],
                ]);
            }

            foreach ($calc['extras'] as $extra) {
                if (empty($extra['product_id']) || (float) $extra['quantity'] <= 0) {
                    continue;
                }
                $recipe->items()->create([
                    'component_product_id' => $extra['product_id'],
                    'quantity' => $extra['quantity'],
                    'unit' => $extra['unit_code'],
                    'wastage_percent' => 0,
                ]);
            }

            return $product->fresh(['recipe.items']);
        });
    }

    /**
     * Descuenta directamente del inventario el filamento y accesorios consumidos
     * en una impresión personalizada o en una impresión fallida (merma).
     *
     * @return array<int, array{name:string, deducted:float, unit:string}>
     */
    public function deductStockFromCalculation(
        array $calc,
        string $mode,
        ?string $notes = null,
        ?int $userId = null,
        bool $includeWastage = false
    ): array {
        $reason = $mode === 'waste' ? 'waste' : 'self_consumption';
        $category = MovementClassifier::categorize(['type' => 'out', 'reason' => $reason, 'quantity' => -1]);
        $notePrefix = $mode === 'waste' ? 'Impresión 3D fallida' : 'Consumo impresión 3D';
        $fullNote = trim(implode(' · ', array_filter([$notePrefix, trim((string) $notes)])));

        // Consolidar cantidades por producto del inventario
        $toDeduct = [];
        foreach ($calc['materials'] as $mat) {
            if (empty($mat['product_id'])) {
                continue;
            }
            $qty = $includeWastage ? (float) $mat['stock_qty_with_wastage'] : (float) $mat['stock_qty_net'];
            if ($qty <= 0) {
                continue;
            }
            $pid = (int) $mat['product_id'];
            $toDeduct[$pid] = ($toDeduct[$pid] ?? 0.0) + $qty;
        }

        if ($mode !== 'waste') {
            foreach ($calc['extras'] as $extra) {
                if (empty($extra['product_id']) || (float) $extra['quantity'] <= 0) {
                    continue;
                }
                $pid = (int) $extra['product_id'];
                $toDeduct[$pid] = ($toDeduct[$pid] ?? 0.0) + (float) $extra['quantity'];
            }
        }

        if (empty($toDeduct)) {
            throw ValidationException::withMessages([
                'materials' => 'Selecciona al menos un filamento o insumo del inventario con cantidad mayor a 0.',
            ]);
        }

        return DB::transaction(function () use ($toDeduct, $reason, $category, $fullNote, $userId) {
            $summary = [];

            foreach ($toDeduct as $productId => $qtyNeeded) {
                $product = Product::with('stockUnit')->findOrFail($productId);
                $rows = StockItem::where('product_id', $product->id)
                    ->orderByDesc('quantity')
                    ->lockForUpdate()
                    ->get();

                $available = round((float) $rows->sum('quantity'), 4);
                $needed = round($qtyNeeded, 4);

                if ($needed > $available + 0.0001) {
                    $unitLabel = $product->stockUnit?->code ?? $product->default_unit ?? 'UND';
                    throw ValidationException::withMessages([
                        'materials' => "{$product->name}: hay {$available} {$unitLabel} en stock y se intentan descontar {$needed} {$unitLabel}.",
                    ]);
                }

                $remaining = $needed;
                foreach ($rows as $row) {
                    $take = min($remaining, (float) $row->quantity);
                    if ($take <= 0) {
                        continue;
                    }

                    $unitCost = (float) $row->average_cost;
                    $newQty = round((float) $row->quantity - $take, 4);
                    $row->quantity = $newQty;
                    $row->save();

                    StockMovement::create([
                        'product_id' => $product->id,
                        'warehouse_id' => $row->warehouse_id,
                        'location_id' => $row->location_id,
                        'unit_id' => $row->unit_id,
                        'movement_date' => now(),
                        'type' => 'out',
                        'reason' => $reason,
                        'category' => $category,
                        'notes' => $fullNote,
                        'quantity' => -1 * $take,
                        'unit' => $row->unit,
                        'unit_cost' => $unitCost,
                        'total_cost' => -1 * $take * $unitCost,
                        'running_quantity' => $newQty,
                        'running_average_cost' => $unitCost,
                        'reference_type' => 'print3d',
                        'performed_by' => $userId,
                    ]);

                    $remaining = round($remaining - $take, 4);
                    if ($remaining <= 0.00005) {
                        break;
                    }
                }

                InventoryService::syncStockQuantity($product);

                $summary[] = [
                    'name' => $product->name,
                    'deducted' => $needed,
                    'unit' => $product->stockUnit?->code ?? $product->default_unit ?? 'UND',
                ];
            }

            return $summary;
        });
    }

    /**
     * Lee metadatos de tiempo y gramos de un archivo .gcode o .3mf
     * (Bambu Studio, OrcaSlicer, PrusaSlicer, SuperSlicer, Cura).
     */
    public function parseSlicerFile(UploadedFile $file): array
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $text = '';

        if ($ext === '3mf') {
            $text = $this->extractTextFrom3mf($file->getRealPath());
        } else {
            $text = $this->readHeadAndTail($file->getRealPath(), 65536);
        }

        return $this->parseSlicerMetadataText($text, $file->getClientOriginalName());
    }

    public function parseSlicerMetadataText(string $text, string $filename = ''): array
    {
        $seconds = null;
        $grams = null;
        $slicer = null;

        if (preg_match('/generated by\s+([^\r\n]+)/i', $text, $m)) {
            $slicer = trim($m[1]);
        } elseif (preg_match('/Creality[\s_]+(?:Print|Slicer|OS)|CXEngine|BambuStudio|OrcaSlicer|PrusaSlicer|Cura_SteamEngine|SuperSlicer/i', $text, $m)) {
            $slicer = trim($m[0]);
        }

        // Tiempo en segundos (Creality Print / Cura: ;TIME:9185.19 | 3MF XML: prediction="16512")
        if (preg_match('/;\s*TIME\s*:\s*([0-9]+(?:\.[0-9]+)?)/i', $text, $m)) {
            $seconds = (int) round((float) $m[1]);
        } elseif (preg_match('/key="prediction"\s+value="([0-9]+(?:\.[0-9]+)?)"/i', $text, $m)) {
            $seconds = (int) round((float) $m[1]);
        } elseif (preg_match('/;\s*(?:estimated printing time(?:\s*\([^)]*\))?|total estimated time|model printing time|estimate\s*time)\s*[:=]\s*([^\r\n]+)/i', $text, $m)) {
            $seconds = $this->parseHumanDurationToSeconds($m[1]);
        }

        // Gramos (Creality Print / Creality Slicer / Bambu / Orca / Prusa / SuperSlicer / 3MF XML)
        if (preg_match('/;\s*total filament (?:used\s*\[g\]|weight\s*\[g\])\s*[:=]\s*([0-9]+(?:[.,][0-9]+)?)/i', $text, $m)) {
            $grams = (float) str_replace(',', '.', $m[1]);
        } elseif (preg_match('/;\s*filament used\s*\[g\]\s*[:=]\s*([^\r\n]+)/i', $text, $m)) {
            $grams = $this->sumNumericList($m[1]);
        } elseif (preg_match('/;\s*(?:filament|material)[\s._]+weight(?:\s*\[g\])?\s*[:=]\s*([0-9]+(?:[.,][0-9]+)?)/i', $text, $m)) {
            $grams = (float) str_replace(',', '.', $m[1]);
        } elseif (preg_match('/key="weight"\s+value="([0-9]+(?:[.,][0-9]+)?)"/i', $text, $m)) {
            $grams = (float) str_replace(',', '.', $m[1]);
        } elseif (preg_match('/used_g="([0-9]+(?:[.,][0-9]+)?)"/i', $text, $m)) {
            // 3MF slice_info.config puede traer varios filamentos: sumar todos
            if (preg_match_all('/used_g="([0-9]+(?:[.,][0-9]+)?)"/i', $text, $all)) {
                $grams = array_sum(array_map(fn ($v) => (float) str_replace(',', '.', $v), $all[1]));
            }
        } elseif (preg_match('/;\s*filament\s+(?:used|length)\s*[:=]\s*([0-9]+(?:[.,][0-9]+)?)\s*m\b/i', $text, $m)) {
            // Fallback Creality Slicer / Cura cuando solo trae metros: convierte a gramos con diámetro y densidad
            $meters = (float) str_replace(',', '.', $m[1]);
            $diameterMm = preg_match('/;\s*material\s+diameter\s*[:=]\s*([0-9]+(?:[.,][0-9]+)?)/i', $text, $dm)
                ? (float) str_replace(',', '.', $dm[1])
                : 1.75;
            $density = preg_match('/;\s*material\s+density\s*[:=]\s*([0-9]+(?:[.,][0-9]+)?)/i', $text, $dn)
                ? (float) str_replace(',', '.', $dn[1])
                : 1.24;
            if ($meters > 0 && $diameterMm > 0 && $density > 0) {
                $radiusCm = ($diameterMm / 10.0) / 2.0;
                $volumeCm3 = ($meters * 100.0) * M_PI * ($radiusCm ** 2);
                $grams = $volumeCm3 * $density;
            }
        }

        $hours = $seconds !== null ? intdiv($seconds, 3600) : null;
        $minutes = $seconds !== null ? (int) round(($seconds % 3600) / 60) : null;
        if ($minutes === 60) {
            $hours = ($hours ?? 0) + 1;
            $minutes = 0;
        }

        return [
            'filename' => $filename,
            'slicer' => $slicer,
            'hours' => $hours,
            'minutes' => $minutes,
            'grams' => $grams !== null ? round($grams, 2) : null,
            'found' => ($seconds !== null || $grams !== null),
        ];
    }

    private function extractTextFrom3mf(string $path): string
    {
        if (!class_exists(ZipArchive::class)) {
            return '';
        }

        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            return '';
        }

        $chunks = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            $lower = strtolower($name);
            if (str_ends_with($lower, 'slice_info.config') || str_ends_with($lower, '.gcode')) {
                $stream = $zip->getStream($name);
                if ($stream) {
                    $head = fread($stream, 65536) ?: '';
                    $tail = '';
                    // Los comentarios finales de Creality Print 5/6 y Orca suelen ir al final del .gcode
                    while (!feof($stream)) {
                        $buf = fread($stream, 65536);
                        if ($buf === false || $buf === '') {
                            break;
                        }
                        $tail = strlen($tail) > 65536 ? substr($tail, -32768) . $buf : $tail . $buf;
                    }
                    fclose($stream);
                    $chunks[] = $head . "\n" . substr($tail, -65536);
                }
            }
        }
        $zip->close();

        return implode("\n", $chunks);
    }

    private function readHeadAndTail(string $path, int $chunkBytes): string
    {
        $size = @filesize($path);
        if ($size === false || $size <= 0) {
            return '';
        }

        $fh = @fopen($path, 'rb');
        if (!$fh) {
            return '';
        }

        $head = fread($fh, min($chunkBytes, $size)) ?: '';
        $tail = '';
        if ($size > $chunkBytes) {
            fseek($fh, max(0, $size - $chunkBytes));
            $tail = fread($fh, $chunkBytes) ?: '';
        }
        fclose($fh);

        return $head . "\n" . $tail;
    }

    private function parseHumanDurationToSeconds(string $raw): ?int
    {
        $total = 0;
        $matched = false;

        if (preg_match('/(\d+)\s*d/i', $raw, $m)) {
            $total += (int) $m[1] * 86400;
            $matched = true;
        }
        if (preg_match('/(\d+)\s*h/i', $raw, $m)) {
            $total += (int) $m[1] * 3600;
            $matched = true;
        }
        if (preg_match('/(\d+)\s*m/i', $raw, $m)) {
            $total += (int) $m[1] * 60;
            $matched = true;
        }
        if (preg_match('/(\d+)\s*s/i', $raw, $m)) {
            $total += (int) $m[1];
            $matched = true;
        }

        return $matched ? $total : null;
    }

    private function sumNumericList(string $raw): ?float
    {
        if (!preg_match_all('/[0-9]+(?:[.,][0-9]+)?/', $raw, $matches) || empty($matches[0])) {
            return null;
        }

        $sum = 0.0;
        foreach ($matches[0] as $val) {
            $sum += (float) str_replace(',', '.', $val);
        }

        return $sum > 0 ? $sum : null;
    }
}
