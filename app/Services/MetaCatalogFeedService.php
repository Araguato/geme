<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Genera el feed CSV estándar de Meta Commerce Manager (WhatsApp Business Catalog / Instagram Shopping).
 *
 * Columnas oficiales requeridas por Meta:
 * id, title, description, availability, condition, price, link, image_link, brand
 * + columnas opcionales recomendadas: item_group_id, additional_image_link, product_type
 */
class MetaCatalogFeedService
{
    public const HEADERS = [
        'id',
        'title',
        'description',
        'availability',
        'condition',
        'price',
        'link',
        'image_link',
        'brand',
        'item_group_id',
        'additional_image_link',
        'product_type',
    ];

    /**
     * Construye las filas del catálogo vendible listas para exportar a CSV de Meta.
     *
     * @return Collection<int, array<int, string>>
     */
    public function rows(string $currency = 'USD'): Collection
    {
        $currency = strtoupper(trim($currency)) === 'VES' ? 'VES' : 'USD';
        $bcvRate = $currency === 'VES' ? ExchangeRateService::getRateForDate(now()) : 0.0;
        if ($currency === 'VES' && $bcvRate <= 0) {
            $currency = 'USD';
        }

        $brand = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';
        $fallbackImage = $this->fallbackImageUrl();

        $products = Product::sellable()
            ->publicCatalog()
            ->where('price', '>', 0)
            ->with(['category', 'mainImage', 'images', 'parent.mainImage', 'parent.images', 'stockItems'])
            ->orderBy('name')
            ->get();

        $usedIds = [];

        return $products->map(function (Product $product) use ($currency, $bcvRate, $brand, $fallbackImage, &$usedIds) {
            $id = $this->uniqueContentId($product, $usedIds);
            $title = $this->buildTitle($product);
            $description = $this->buildDescription($product, $title);
            $availability = $this->availabilityFor($product);

            $basePrice = (float) $product->price;
            $amount = $currency === 'VES' ? round($basePrice * $bcvRate, 2) : round($basePrice, 2);
            $price = number_format($amount, 2, '.', '') . ' ' . $currency;

            $targetId = $product->parent_product_id ?: $product->id;
            $link = route('catalog.show', ['product' => $targetId]);

            [$imageLink, $additionalImages] = $this->imageUrls($product, $fallbackImage);
            $groupId = $product->parent_product_id ? 'GRP-' . $product->parent_product_id : '';
            $productType = (string) ($product->category?->name ?? '');

            return [
                $id,
                $title,
                $description,
                $availability,
                'new',
                $price,
                $link,
                $imageLink,
                mb_substr($brand, 0, 100),
                $groupId,
                implode(',', $additionalImages),
                mb_substr($productType, 0, 200),
            ];
        });
    }

    /**
     * Renderiza el contenido CSV UTF-8 completo (con encabezados Meta).
     */
    public function toCsv(string $currency = 'USD'): string
    {
        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, self::HEADERS);

        foreach ($this->rows($currency) as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = (string) stream_get_contents($handle);
        fclose($handle);

        return $csv;
    }

    private function uniqueContentId(Product $product, array &$usedIds): string
    {
        $raw = trim((string) $product->sku);
        $candidate = $raw !== '' ? preg_replace('/\s+/', '-', $raw) : 'PROD-' . $product->id;
        $candidate = mb_substr((string) $candidate, 0, 100);

        if (isset($usedIds[$candidate])) {
            $candidate = mb_substr('PROD-' . $product->id, 0, 100);
        }
        $usedIds[$candidate] = true;

        return $candidate;
    }

    private function buildTitle(Product $product): string
    {
        $title = trim((string) $product->name);

        if ($product->isVariant() && is_array($product->variant_attributes) && !empty($product->variant_attributes)) {
            $attrs = collect($product->variant_attributes)
                ->filter(fn ($v) => trim((string) $v) !== '')
                ->values()
                ->implode(' / ');

            if ($attrs !== '' && !str_contains(mb_strtolower($title), mb_strtolower($attrs))) {
                $title .= ' (' . $attrs . ')';
            }
        }

        return mb_substr($title !== '' ? $title : 'Producto #' . $product->id, 0, 200);
    }

    private function buildDescription(Product $product, string $fallbackTitle): string
    {
        $raw = trim((string) ($product->description ?: $product->parent?->description ?: ''));
        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($raw)) ?? '');

        if ($plain === '') {
            $plain = $fallbackTitle;
        }

        return mb_substr($plain, 0, 5000);
    }

    private function availabilityFor(Product $product): string
    {
        if (!$product->is_stock_tracked) {
            return 'available for order';
        }

        if ($product->is_prepared) {
            return 'in stock';
        }

        $stock = (float) $product->stockItems->sum('quantity');

        return $stock > 0 ? 'in stock' : 'out of stock';
    }

    /**
     * @return array{0: string, 1: array<int, string>}
     */
    private function imageUrls(Product $product, string $fallback): array
    {
        $urls = [];

        $candidates = collect([
            $product->mainImage?->path,
            ...$product->images->pluck('path')->all(),
            $product->image_path,
            $product->parent?->mainImage?->path,
            ...($product->parent?->images?->pluck('path')->all() ?? []),
            $product->parent?->image_path,
        ])->filter(fn ($p) => is_string($p) && trim($p) !== '');

        foreach ($candidates as $path) {
            $url = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
                ? $path
                : asset('storage/' . ltrim($path, '/'));
            if (!in_array($url, $urls, true)) {
                $urls[] = $url;
            }
        }

        if (empty($urls)) {
            return [$fallback, []];
        }

        $main = array_shift($urls);

        return [$main, array_slice($urls, 0, 10)];
    }

    private function fallbackImageUrl(): string
    {
        $logo = trim((string) Setting::get('theme_logo_url', ''));
        if ($logo !== '') {
            if (str_starts_with($logo, 'http://') || str_starts_with($logo, 'https://')) {
                return $logo;
            }

            return url($logo);
        }

        return asset('logo-quorisk.jpg');
    }
}
