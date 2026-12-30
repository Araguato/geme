<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Print3dPrinter;
use App\Models\Product;
use App\Services\ExchangeRateService;
use App\Services\Print3dService;
use Illuminate\Http\Request;

class Print3dCalculatorController extends Controller
{
    public function index(Print3dService $print3d)
    {
        abort_unless($print3d->isEnabled(), 404);

        $config = $print3d->getConfig();
        $printers = Print3dPrinter::where('is_active', true)->orderBy('name')->get();
        $materials = $print3d->inventoryMaterials();
        $categories = Category::where('is_active', true)->orderBy('name')->get();
        $existingPrepared = Product::where('is_active', true)
            ->where('is_prepared', true)
            ->whereNull('parent_product_id')
            ->orderBy('name')
            ->get(['id', 'name', 'category_id', 'sku', 'price']);
        $bcvRate = (float) (ExchangeRateService::getRateForDate(now()) ?: 0);
        $canManageInventory = (bool) auth()->user()?->hasAnyRole(['admin', 'almacenista', 'supervisor']);

        return view('print3d.calculator', [
            'config' => $config,
            'printers' => $printers,
            'printersPayload' => $printers->map(fn (Print3dPrinter $p) => $p->toCalculatorArray())->values(),
            'materials' => $materials,
            'categories' => $categories,
            'existingPrepared' => $existingPrepared,
            'bcvRate' => $bcvRate,
            'canManageInventory' => $canManageInventory,
        ]);
    }

    public function parseSlicer(Request $request, Print3dService $print3d)
    {
        abort_unless($print3d->isEnabled(), 404);

        $request->validate([
            'slicer_file' => ['required', 'file', 'max:30720'],
        ]);

        $file = $request->file('slicer_file');
        $ext = strtolower($file->getClientOriginalExtension());
        if (!in_array($ext, ['gcode', 'gco', 'g', '3mf'], true)) {
            return response()->json([
                'ok' => false,
                'message' => 'Formato no soportado. Sube un archivo .gcode o .3mf exportado desde tu laminador.',
            ], 422);
        }

        $parsed = $print3d->parseSlicerFile($file);

        return response()->json([
            'ok' => $parsed['found'],
            'data' => $parsed,
            'message' => $parsed['found']
                ? 'Metadatos leídos correctamente.'
                : 'No se encontró tiempo ni gramos en los comentarios del archivo. Puedes ingresarlos manualmente.',
        ]);
    }

    public function saveProduct(Request $request, Print3dService $print3d)
    {
        abort_unless($print3d->isEnabled(), 404);

        $data = $request->validate(array_merge($this->calculationRules(), [
            'existing_product_id' => ['nullable', 'exists:products,id'],
            'category_id' => ['required_without:existing_product_id', 'nullable', 'exists:categories,id'],
            'product_name' => ['required_without:existing_product_id', 'nullable', 'string', 'max:255'],
            'sku' => ['nullable', 'string', 'max:50', 'unique:products,sku'],
            'description' => ['nullable', 'string', 'max:2000'],
            'final_price' => ['nullable', 'numeric', 'min:0'],
            'show_in_catalog' => ['nullable', 'boolean'],
        ]));

        $printer = !empty($data['printer_id']) ? Print3dPrinter::find($data['printer_id']) : null;
        $calc = $print3d->calculate($data, $printer);

        $product = $print3d->saveAsProductWithRecipe([
            'existing_product_id' => $data['existing_product_id'] ?? null,
            'category_id' => $data['category_id'] ?? null,
            'name' => $data['product_name'] ?? null,
            'sku' => $data['sku'] ?? null,
            'description' => $data['description'] ?? null,
            'price' => $data['final_price'] ?? null,
            'show_in_catalog' => $request->boolean('show_in_catalog', true),
        ], $calc);

        return redirect()
            ->route('products.edit', $product)
            ->with('success', "Producto «{$product->name}» guardado con su receta 3D (costo unitario \$ " . number_format($calc['unit_cost'], 2) . ", precio \$ " . number_format((float) $product->price, 2) . ').');
    }

    public function deductStock(Request $request, Print3dService $print3d)
    {
        abort_unless($print3d->isEnabled(), 404);

        $data = $request->validate(array_merge($this->calculationRules(), [
            'deduct_mode' => ['required', 'in:production,waste'],
            'deduct_notes' => ['nullable', 'string', 'max:200'],
            'include_wastage' => ['nullable', 'boolean'],
        ]));

        $printer = !empty($data['printer_id']) ? Print3dPrinter::find($data['printer_id']) : null;
        $calc = $print3d->calculate($data, $printer);

        $summary = $print3d->deductStockFromCalculation(
            $calc,
            $data['deduct_mode'],
            $data['deduct_notes'] ?? null,
            $request->user()?->id,
            $request->boolean('include_wastage', false)
        );

        $itemsText = collect($summary)
            ->map(fn ($row) => "{$row['name']} (-{$row['deducted']} {$row['unit']})")
            ->implode(', ');

        $label = $data['deduct_mode'] === 'waste' ? 'Merma registrada' : 'Consumo descontado';

        return redirect()
            ->route('print3d.calculator')
            ->with('success', "{$label} en inventario: {$itemsText}.");
    }

    private function calculationRules(): array
    {
        return [
            'printer_id' => ['nullable', 'exists:print3d_printers,id'],
            'batch_qty' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'print_hours' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'print_minutes' => ['nullable', 'numeric', 'min:0', 'max:59'],
            'failure_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'markup_percent' => ['nullable', 'numeric', 'min:0', 'max:2000'],
            'prep_minutes' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'post_minutes' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'prep_hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'post_hourly_rate' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'packaging_usd' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'other_usd' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'materials' => ['nullable', 'array'],
            'materials.*.product_id' => ['nullable', 'exists:products,id'],
            'materials.*.name' => ['nullable', 'string', 'max:120'],
            'materials.*.grams' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'materials.*.grams_per_stock_unit' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'materials.*.spool_price' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'materials.*.spool_weight_grams' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
            'extras' => ['nullable', 'array'],
            'extras.*.product_id' => ['nullable', 'exists:products,id'],
            'extras.*.name' => ['nullable', 'string', 'max:120'],
            'extras.*.quantity' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'extras.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ];
    }
}
