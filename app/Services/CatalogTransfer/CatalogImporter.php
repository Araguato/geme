<?php

namespace App\Services\CatalogTransfer;

use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductImage;
use App\Models\Unit;
use App\Services\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class CatalogImporter
{
    public const MAX_ROWS = 5000;
    public const MAX_ENTRIES = 12000;
    public const MAX_UNCOMPRESSED = 300 * 1024 * 1024;
    public const MAX_IMAGE = 5 * 1024 * 1024;
    private const EXT = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

    private const PRODUCT_ALIASES = [
        'name' => 'nombre', 'category_name' => 'categoria', 'category' => 'categoria', 'price' => 'precio',
        'description' => 'descripcion', 'is_active' => 'activo', 'stock' => 'existencias', 'stock_quantity' => 'existencias',
        'cost' => 'costo', 'barcode' => 'codigos_barras', 'barcodes' => 'codigos_barras', 'ean' => 'codigos_barras', 'unit' => 'unidad_defecto',
    ];

    private const TEXT = ['nombre' => 'name', 'descripcion' => 'description', 'descripcion_zh' => 'description_zh',
        'proveedor' => 'supplier_name', 'unidad_defecto' => 'default_unit', 'unidad_compra' => 'purchase_unit', 'unidad_medida' => 'measurement_unit'];
    private const NUM = ['precio' => 'price', 'costo' => 'cost', 'margen_porcentaje' => 'markup_percent', 'iva_porcentaje' => 'tax_rate',
        'factor_compra' => 'purchase_unit_factor', 'punto_reorden' => 'reorder_point', 'cantidad_preferida' => 'preferred_quantity', 'cantidad_alerta' => 'warning_quantity'];
    private const BOOL = ['activo' => 'is_active', 'iva_incluido' => 'is_tax_inclusive', 'es_servicio' => 'is_service', 'controla_stock' => 'is_stock_tracked',
        'es_preparado' => 'is_prepared', 'es_materia_prima' => 'is_raw_material', 'permite_cambiar_precio' => 'is_price_change_allowed'];

    public array $report = [
        'categorias_creadas' => 0, 'categorias_actualizadas' => 0,
        'productos_creados' => 0, 'productos_actualizados' => 0,
        'imagenes' => 0, 'errores' => [], 'avisos' => [],
    ];

    private ?ZipArchive $zip = null;
    private array $units = [];
    private array $categoryCache = [];
    private array $parentLinks = [];

    public function __construct(private bool $dryRun = true, private bool $withStock = false, private ?int $userId = null)
    {
    }

    public function importFile(string $path, string $originalName): array
    {
        if (strtolower(pathinfo($originalName, PATHINFO_EXTENSION)) === 'zip') {
            return $this->importZip($path);
        }

        return $this->run(null, file_get_contents($path));
    }

    public function importZip(string $path): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('El servidor no tiene la extensión ZIP de PHP. Suba un CSV sin imágenes.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path) !== true) {
            throw new RuntimeException('El archivo no es un ZIP válido.');
        }
        if ($zip->numFiles > self::MAX_ENTRIES) {
            throw new RuntimeException('El ZIP tiene demasiados archivos.');
        }
        $total = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $st = $zip->statIndex($i);
            $name = (string) $st['name'];
            if (str_contains($name, '..') || str_contains($name, '\\') || str_starts_with($name, '/')) {
                throw new RuntimeException('El ZIP contiene rutas no permitidas.');
            }
            $total += (int) $st['size'];
        }
        if ($total > self::MAX_UNCOMPRESSED) {
            throw new RuntimeException('El contenido descomprimido es demasiado grande.');
        }
        $this->zip = $zip;

        $products = $zip->getFromName('productos.csv');
        if ($products === false) {
            throw new RuntimeException('El ZIP no contiene productos.csv.');
        }
        $cats = $zip->getFromName('categorias.csv');

        try {
            return $this->run($cats === false ? null : $cats, $products);
        } finally {
            $zip->close();
        }
    }

    private function run(?string $categoriesCsv, string $productsCsv): array
    {
        [, $productRows] = Csv::parse($productsCsv, self::PRODUCT_ALIASES);
        if (count($productRows) > self::MAX_ROWS) {
            throw new RuntimeException('Máximo ' . self::MAX_ROWS . ' productos por importación.');
        }
        if ($productRows === []) {
            throw new RuntimeException('El archivo de productos no tiene filas.');
        }

        DB::beginTransaction();
        try {
            if ($categoriesCsv !== null) {
                [, $catRows] = Csv::parse($categoriesCsv, ['name' => 'nombre', 'description' => 'descripcion', 'is_active' => 'activa']);
                foreach ($catRows as $i => $row) {
                    $this->safely('categorias.csv fila ' . ($i + 2), fn () => $this->category($row));
                }
            }
            foreach ($productRows as $i => $row) {
                $this->safely('productos.csv fila ' . ($i + 2), fn () => $this->product($row));
            }
            foreach ($this->parentLinks as [$id, $parentSku]) {
                $parent = Product::where('sku', $parentSku)->first();
                if ($parent && $parent->id !== $id) {
                    Product::whereKey($id)->update(['parent_product_id' => $parent->id]);
                } else {
                    $this->report['avisos'][] = "Producto padre con SKU {$parentSku} no encontrado.";
                }
            }
            $this->dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $this->report;
    }

    private function safely(string $where, callable $fn): void
    {
        try {
            DB::transaction($fn);
        } catch (\Throwable $e) {
            $this->report['errores'][] = $where . ': ' . $e->getMessage();
        }
    }

    private function category(array $row): void
    {
        $name = $row['nombre'] ?? '';
        if ($name === '') {
            throw new RuntimeException('falta el nombre');
        }
        $cat = $this->findCategory($name) ?? new Category(['is_active' => true]);
        $isNew = ! $cat->exists;
        $cat->name = $cat->name ?: $name;
        if (($row['descripcion'] ?? '') !== '') {
            $cat->description = $row['descripcion'];
        }
        if (($row['activa'] ?? '') !== '') {
            $cat->is_active = $this->bool($row['activa']);
        }
        if (($row['area_preparacion'] ?? '') !== '') {
            $cat->prep_area = $row['area_preparacion'];
        }
        if (($row['imagen'] ?? '') !== '') {
            $stored = $this->storeImage($row['imagen'], 'categories');
            if ($stored) {
                $cat->image_path = $stored;
            }
        }
        $cat->save();
        $this->categoryCache[mb_strtolower($name)] = $cat;
        $this->report[$isNew ? 'categorias_creadas' : 'categorias_actualizadas']++;
    }

    private function findCategory(string $name): ?Category
    {
        $key = mb_strtolower($name);

        return $this->categoryCache[$key] ??= Category::whereRaw('LOWER(name) = ?', [$key])->first();
    }

    private function product(array $row): void
    {
        $name = $row['nombre'] ?? '';
        $sku = $row['sku'] ?? '';
        $catName = $row['categoria'] ?? '';

        $category = null;
        if ($catName !== '') {
            $category = $this->findCategory($catName);
            if (! $category) {
                $category = Category::create(['name' => $catName, 'is_active' => true]);
                $this->categoryCache[mb_strtolower($catName)] = $category;
                $this->report['categorias_creadas']++;
            }
        }

        $product = null;
        if ($sku !== '') {
            $product = Product::where('sku', $sku)->first();
        } else {
            if (($row['codigos_barras'] ?? '') !== '') {
                $firstCode = trim(explode(':', explode('|', $row['codigos_barras'])[0] ?? '', 2)[0] ?? '');
                if ($firstCode !== '') {
                    $barcodeMatch = ProductBarcode::where('barcode', $firstCode)->first();
                    if ($barcodeMatch) {
                        $product = Product::find($barcodeMatch->product_id);
                    }
                }
            }
            if (! $product && $name !== '') {
                $product = Product::where('name', $name)->where('category_id', $category?->id)->first();
            }
        }
        if (! $product && $name === '') {
            throw new RuntimeException('falta el nombre');
        }

        $isNew = ! $product;
        $product ??= new Product(['price' => 0, 'is_active' => true]);
        if ($isNew && ! $category) {
            $category = $this->findCategory('Sin categoría');
            if (! $category) {
                $category = Category::create(['name' => 'Sin categoría', 'is_active' => true]);
                $this->categoryCache['sin categoría'] = $category;
                $this->report['categorias_creadas']++;
            }
        }

        if ($isNew && $sku !== '') {
            $product->sku = $sku;
        }
        if ($category) {
            $product->category_id = $category->id;
        }
        foreach (self::TEXT as $col => $attr) {
            if (($row[$col] ?? '') !== '') {
                $product->{$attr} = $row[$col];
            }
        }
        foreach (self::NUM as $col => $attr) {
            if (($row[$col] ?? '') !== '') {
                $product->{$attr} = $this->number($row[$col], $col);
            }
        }
        foreach (self::BOOL as $col => $attr) {
            if (($row[$col] ?? '') !== '') {
                $product->{$attr} = $this->bool($row[$col]);
            }
        }
        foreach (['unidad_stock' => 'stock_unit_id', 'unidad_base' => 'base_unit_id'] as $col => $attr) {
            if (($row[$col] ?? '') !== '') {
                $product->{$attr} = $this->unit($row[$col])->id;
            }
        }
        if (($row['atributos_variante'] ?? '') !== '') {
            $attrs = [];
            foreach (explode('|', $row['atributos_variante']) as $pair) {
                [$k, $v] = array_pad(explode('=', $pair, 2), 2, '');
                if (trim($k) !== '') {
                    $attrs[trim($k)] = trim($v);
                }
            }
            $product->variant_attributes = $attrs;
        }
        $product->save();

        if (($row['producto_padre_sku'] ?? '') !== '') {
            $this->parentLinks[] = [$product->id, $row['producto_padre_sku']];
        }
        if (($row['codigos_barras'] ?? '') !== '') {
            $this->barcodes($product, $row['codigos_barras']);
        }
        if (($row['imagenes'] ?? '') !== '') {
            $this->productImages($product, $row['imagenes']);
        }
        if ($this->withStock && ($row['existencias'] ?? '') !== '' && $product->is_stock_tracked && ! $product->is_service) {
            InventoryService::setProductQuantity($product, $this->number($row['existencias'], 'existencias'), 'catalog_import', $this->userId);
        }

        $this->report[$isNew ? 'productos_creados' : 'productos_actualizados']++;
    }

    private function barcodes(Product $product, string $cell): void
    {
        $seen = [];
        foreach (explode('|', $cell) as $item) {
            [$code, $label, $mult] = array_pad(explode(':', $item, 3), 3, '');
            $code = trim($code);
            if ($code === '' || isset($seen[mb_strtolower($code)])) {
                continue;
            }
            if (mb_strlen($code) > 50) {
                $this->report['avisos'][] = "Código {$code} supera 50 caracteres; se omitió.";
                continue;
            }
            $seen[mb_strtolower($code)] = true;
            $multiplier = $mult !== '' ? $this->number($mult, 'multiplicador') : 1.0;
            if ($multiplier <= 0) {
                throw new RuntimeException("multiplicador no válido para código {$code}: '{$mult}'");
            }
            $existing = ProductBarcode::where('barcode', $code)->first();
            if ($existing && $existing->product_id !== $product->id) {
                $this->report['avisos'][] = "Código {$code} ya pertenece a otro producto; se omitió.";
                continue;
            }
            ProductBarcode::updateOrCreate(
                ['barcode' => $code],
                ['product_id' => $product->id, 'label' => trim($label) ?: null, 'multiplier' => $multiplier]
            );
        }
    }

    private function productImages(Product $product, string $cell): void
    {
        $hasMain = $product->images()->where('is_main', true)->exists();
        $sort = (int) $product->images()->max('sort_order');
        foreach (explode('|', $cell) as $ref) {
            $path = $this->storeImage(trim($ref), 'products');
            if (! $path || $product->images()->where('path', $path)->exists()) {
                continue;
            }
            ProductImage::create([
                'product_id' => $product->id, 'path' => $path, 'original_name' => basename($ref),
                'is_main' => ! $hasMain, 'sort_order' => ++$sort,
            ]);
            if (! $hasMain) {
                $product->forceFill(['image_path' => $path])->save();
                $hasMain = true;
            }
            $this->report['imagenes']++;
        }
    }

    /** Guarda la imagen del ZIP con nombre = sha1 (así la misma foto nunca se duplica). Devuelve la ruta relativa o null. */
    private function storeImage(string $ref, string $dir): ?string
    {
        if (! $this->zip || $ref === '') {
            if ($ref !== '') {
                $this->report['avisos'][] = "Imagen {$ref}: solo se importan imágenes desde un ZIP.";
            }

            return null;
        }
        $ref = ltrim(str_replace('\\', '/', $ref), '/');
        if (! str_starts_with($ref, 'imagenes/') || str_contains($ref, '..')) {
            $this->report['avisos'][] = "Imagen {$ref}: ruta no válida.";

            return null;
        }
        $ext = strtolower(pathinfo($ref, PATHINFO_EXTENSION));
        $bytes = in_array($ext, self::EXT, true) ? $this->zip->getFromName($ref) : false;
        if ($bytes === false || strlen($bytes) > self::MAX_IMAGE || @getimagesizefromstring($bytes) === false) {
            $this->report['avisos'][] = "Imagen {$ref}: no encontrada, demasiado grande o no es una imagen válida.";

            return null;
        }
        $path = $dir . '/' . sha1($bytes) . '.' . ($ext === 'jpeg' ? 'jpg' : $ext);
        if (! $this->dryRun && ! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, $bytes);
        }

        return $path;
    }

    private function unit(string $value): Unit
    {
        $key = mb_strtolower($value);

        return $this->units[$key] ??= Unit::whereRaw('LOWER(code) = ?', [$key])->orWhereRaw('LOWER(name) = ?', [$key])->first()
            ?? throw new RuntimeException("unidad '{$value}' no existe");
    }

    private function bool(string $v): bool
    {
        $v = mb_strtolower(trim($v));
        if (in_array($v, ['si', 'sí', 's', '1', 'true', 'yes', 'y'], true)) {
            return true;
        }
        if (in_array($v, ['no', 'n', '0', 'false'], true)) {
            return false;
        }
        throw new RuntimeException("valor si/no no válido: '{$v}'");
    }

    private function number(string $v, string $col): float
    {
        $v = str_replace(' ', '', $v);
        if (str_contains($v, ',') && str_contains($v, '.')) {
            $v = str_replace(',', '', $v);
        } else {
            $v = str_replace(',', '.', $v);
        }
        if (! is_numeric($v)) {
            throw new RuntimeException("número no válido en {$col}: '{$v}'");
        }

        return (float) $v;
    }
}
