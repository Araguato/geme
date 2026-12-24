<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Services\CatalogTransfer\CatalogExporter;
use App\Services\CatalogTransfer\CatalogImporter;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class CatalogTransferController extends Controller
{
    public function index(Request $request, CatalogExporter $exporter)
    {
        $categories = Category::withCount('products')->orderBy('name')->get();
        $uncategorizedCount = Product::whereNull('category_id')->count();

        // Detecta prefijos repetidos (ej. "Tecno · ...") para ofrecer selección rápida por grupo
        $categoryGroups = $categories
            ->map(function (Category $cat) {
                if (preg_match('/^([^·\-\/|]+?)\s*[·\-\/|]\s*.+$/u', $cat->name, $m)) {
                    return ['prefix' => trim($m[1]), 'id' => $cat->id];
                }

                return null;
            })
            ->filter()
            ->groupBy('prefix')
            ->filter(fn ($items) => $items->count() >= 2)
            ->map(fn ($items) => $items->pluck('id')->values()->all())
            ->all();

        $preselectedCategoryIds = $this->parseCategoryIds($request);

        return view('catalog.transfer', [
            'counts' => $exporter->counts(),
            'categories' => $categories,
            'categoryGroups' => $categoryGroups,
            'uncategorizedCount' => $uncategorizedCount,
            'preselectedCategoryIds' => $preselectedCategoryIds,
            'zipOk' => class_exists(\ZipArchive::class),
            'report' => session('catalog_report'),
        ]);
    }

    public function export(Request $request, CatalogExporter $exporter)
    {
        $format = strtolower((string) $request->query('format', 'zip')) === 'csv' ? 'csv' : 'zip';
        $withImages = $format === 'zip' && $request->boolean('images', true);

        $scope = (string) $request->query('scope', '');
        $selectedIds = $this->parseCategoryIds($request);
        $includeUncategorized = $request->boolean('include_uncategorized', false);

        // Si pidió filtrar por categorías específicas, exigir al menos una selección
        if ($scope === 'selected' && empty($selectedIds) && ! $includeUncategorized) {
            return back()->with('error', 'Selecciona al menos una categoría para exportar (o elige "Todas las categorías").');
        }

        $isFiltered = $scope === 'selected' || ! empty($selectedIds) || $includeUncategorized;
        $categoryIds = $isFiltered ? $selectedIds : null;

        $filename = $this->buildExportFilename($format, $categoryIds, $includeUncategorized);
        $auditData = [
            'format' => $format,
            'with_images' => $withImages,
            'category_ids' => $categoryIds,
            'include_uncategorized' => $includeUncategorized,
        ];

        if ($format === 'csv') {
            $csv = $exporter->buildProductsCsv($categoryIds, $includeUncategorized);
            $this->audit($request, 'catalog.export', 'Exportación CSV de productos', $auditData);

            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
            ]);
        }

        try {
            $path = $exporter->build($withImages, $categoryIds, $includeUncategorized);
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        $this->audit($request, 'catalog.export', 'Exportación de catálogo', $auditData);

        return response()->download($path, $filename)->deleteFileAfterSend(true);
    }

    /**
     * @return array<int, int>
     */
    private function parseCategoryIds(Request $request): array
    {
        $raw = $request->query('category_ids');
        $ids = [];

        if (is_array($raw)) {
            $ids = $raw;
        } elseif (is_string($raw) && trim($raw) !== '') {
            $ids = explode(',', $raw);
        } elseif ($request->filled('category_id')) {
            $ids = [$request->query('category_id')];
        }

        return collect($ids)
            ->map(fn ($v) => (int) $v)
            ->filter(fn ($v) => $v > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function buildExportFilename(string $format, ?array $categoryIds, bool $includeUncategorized): string
    {
        $prefix = $format === 'csv' ? 'productos' : 'catalogo';
        $ext = $format === 'csv' ? 'csv' : 'zip';
        $stamp = now()->format('Ymd_His');

        if ($categoryIds === null) {
            return "{$prefix}_{$stamp}.{$ext}";
        }

        $count = count($categoryIds);
        if ($count === 1 && ! $includeUncategorized) {
            $name = Category::whereKey($categoryIds[0])->value('name');
            $slug = Str::slug((string) $name) ?: 'categoria';
            $slug = substr($slug, 0, 40);

            return "{$prefix}_{$slug}_{$stamp}.{$ext}";
        }

        if ($count === 0 && $includeUncategorized) {
            return "{$prefix}_sin-categoria_{$stamp}.{$ext}";
        }

        $label = $count . '-categorias' . ($includeUncategorized ? '-y-sin-cat' : '');

        return "{$prefix}_{$label}_{$stamp}.{$ext}";
    }

    public function import(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'max:' . (200 * 1024), 'mimes:zip,csv,txt'],
        ]);

        $dry = $request->boolean('dry_run');
        $file = $request->file('file');

        try {
            $importer = new CatalogImporter($dry, $request->boolean('with_stock'), $request->user()->id);
            $report = $importer->importFile($file->getRealPath(), $file->getClientOriginalName());
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo importar: ' . $e->getMessage());
        }

        $report['simulacion'] = $dry;
        $this->audit($request, $dry ? 'catalog.import_dry_run' : 'catalog.import', 'Importación de catálogo: ' . $file->getClientOriginalName(),
            collect($report)->except(['errores', 'avisos'])->all());

        return redirect()->route('catalog.transfer')->with('catalog_report', $report);
    }

    private function audit(Request $request, string $action, string $description, array $data): void
    {
        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => $action,
            'entity_type' => 'catalog',
            'description' => $description,
            'data_after' => $data,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);
    }
}
