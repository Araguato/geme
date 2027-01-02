<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\Services\ExchangeRateService;
use App\Services\MetaCatalogFeedService;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function index(Request $request)
    {
        $categoryId = $request->query('category_id');
        $search = trim((string) $request->query('search', ''));

        $query = Product::publicCatalog()
            ->whereNull('parent_product_id')
            ->with([
                'category',
                'mainImage',
                'images',
                'stockItems',
                'variants' => fn ($q) => $q->where('is_active', true)->where('is_raw_material', false)->where('show_in_catalog', true)->with('stockItems'),
            ])
            ->when($categoryId, fn ($q) => $q->where('category_id', $categoryId))
            ->when($search !== '', fn ($q) => $q->searchTerm($search))
            ->orderBy('name');

        $products = $query->paginate(24)->withQueryString();
        $categories = Category::where('is_active', true)
            ->where('show_in_catalog', true)
            ->orderBy('name')
            ->get();

        $selectedCategory = $categoryId ? $categories->firstWhere('id', (int) $categoryId) : null;
        $bcvRate = ExchangeRateService::getRateForDate(now());
        $whatsapp = trim((string) Setting::get('business_whatsapp', ''));
        $businessName = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';

        return view('catalog.index', compact(
            'products',
            'categories',
            'selectedCategory',
            'categoryId',
            'search',
            'bcvRate',
            'whatsapp',
            'businessName'
        ));
    }

    public function show(Product $product)
    {
        // Materias primas, productos inactivos u ocultos (propios o por categoría) no son públicos
        abort_unless($product->isVisibleInPublicCatalog(), 404);

        $product->load([
            'category',
            'barcodes',
            'mainImage',
            'images',
            'stockItems',
            'variants' => fn ($q) => $q->where('is_active', true)->where('is_raw_material', false)->where('show_in_catalog', true)->with('stockItems'),
            'variantAttributes',
        ]);

        $bcvRate = ExchangeRateService::getRateForDate(now());
        $whatsapp = trim((string) Setting::get('business_whatsapp', ''));
        $businessName = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';

        return view('catalog.show', compact('product', 'bcvRate', 'whatsapp', 'businessName'));
    }

    public function showByBarcode(string $barcode)
    {
        $barcode = trim($barcode);
        $product = Product::publicCatalog()
            ->whereHas('barcodes', fn ($q) => $q->where('barcode', $barcode))
            ->first();

        if (!$product) {
            abort(404, 'Producto no encontrado');
        }

        return $this->show($product);
    }

    /**
     * Feed CSV estándar para Meta Commerce Manager (WhatsApp Business Catalog / Instagram Shopping).
     */
    public function metaFeed(Request $request, MetaCatalogFeedService $feedService)
    {
        $currency = strtoupper((string) $request->query('currency', 'USD'));
        $csv = $feedService->toCsv($currency);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'public, max-age=900',
        ];

        if ($request->boolean('download')) {
            $headers['Content-Disposition'] = 'attachment; filename="meta-catalogo-' . now()->format('Ymd') . '.csv"';
        }

        return response($csv, 200, $headers);
    }
}
