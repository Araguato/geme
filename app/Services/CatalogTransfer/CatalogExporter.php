<?php

namespace App\Services\CatalogTransfer;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use ZipArchive;

class CatalogExporter
{
    public const CATEGORY_HEADER = ['nombre', 'descripcion', 'activa', 'area_preparacion', 'imagen'];

    public const PRODUCT_HEADER = [
        'sku', 'nombre', 'categoria', 'descripcion', 'descripcion_zh', 'precio', 'costo', 'margen_porcentaje',
        'iva_porcentaje', 'iva_incluido', 'activo', 'es_servicio', 'controla_stock', 'es_preparado',
        'es_materia_prima', 'permite_cambiar_precio', 'unidad_stock', 'unidad_base', 'unidad_defecto',
        'unidad_compra', 'factor_compra', 'unidad_medida', 'punto_reorden', 'cantidad_preferida',
        'cantidad_alerta', 'proveedor', 'producto_padre_sku', 'atributos_variante', 'codigos_barras',
        'imagenes', 'existencias',
    ];

    /** Crea el ZIP en un archivo temporal y devuelve su ruta. */
    public function build(bool $withImages = true): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('El servidor no tiene la extensión ZIP de PHP instalada.');
        }

        $path = tempnam(sys_get_temp_dir(), 'catalogo');
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear el archivo ZIP.');
        }

        $disk = Storage::disk('public');
        $imageCount = 0;

        // Categorías
        $catRows = [];
        foreach (Category::orderBy('name')->get() as $c) {
            $img = '';
            if ($withImages && $c->image_path && $disk->exists($c->image_path)) {
                $img = 'imagenes/categorias/' . $this->slug($c->name) . '_' . basename($c->image_path);
                $zip->addFile($disk->path($c->image_path), $img);
                $imageCount++;
            }
            $catRows[] = [Csv::safe($c->name), Csv::safe($c->description), $c->is_active ? 'si' : 'no', $c->prep_area, $img];
        }
        $zip->addFromString('categorias.csv', Csv::write(self::CATEGORY_HEADER, $catRows));

        // Productos
        $prodRows = [];
        $parents = Product::whereNotNull('parent_product_id')->pluck('parent_product_id')->unique();
        $skuById = Product::whereIn('id', $parents)->pluck('sku', 'id');

        Product::with(['category', 'images', 'barcodes', 'stockUnit', 'baseUnit'])->orderBy('id')->chunk(200, function ($chunk) use (&$prodRows, $zip, $disk, $withImages, &$imageCount, $skuById) {
            foreach ($chunk as $p) {
                $imgs = [];
                if ($withImages) {
                    foreach ($p->images as $n => $im) {
                        if ($im->path && $disk->exists($im->path)) {
                            $name = 'imagenes/productos/' . $p->id . '/' . ($n + 1) . '_' . basename($im->path);
                            $zip->addFile($disk->path($im->path), $name);
                            $imgs[] = $name;
                            $imageCount++;
                        }
                    }
                }
                $attrs = collect($p->variant_attributes ?? [])->map(fn ($v, $k) => $k . '=' . (is_scalar($v) ? $v : json_encode($v)))->implode('|');
                $codes = $p->barcodes->map(fn ($b) => $b->barcode . ':' . $b->label . ':' . rtrim(rtrim(number_format((float) $b->multiplier, 4, '.', ''), '0'), '.'))->implode('|');
                $bool = fn ($v) => $v ? 'si' : 'no';

                $prodRows[] = [
                    $p->sku, Csv::safe($p->name), Csv::safe($p->category?->name), Csv::safe($p->description), Csv::safe($p->description_zh),
                    $p->price, $p->cost, $p->markup_percent, $p->tax_rate, $bool($p->is_tax_inclusive), $bool($p->is_active),
                    $bool($p->is_service), $bool($p->is_stock_tracked), $bool($p->is_prepared), $bool($p->is_raw_material),
                    $bool($p->is_price_change_allowed), $p->stockUnit?->code, $p->baseUnit?->code, $p->default_unit,
                    $p->purchase_unit, $p->purchase_unit_factor, $p->measurement_unit, $p->reorder_point, $p->preferred_quantity,
                    $p->warning_quantity, Csv::safe($p->supplier_name), $p->parent_product_id ? ($skuById[$p->parent_product_id] ?? '') : '',
                    Csv::safe($attrs), $codes, implode('|', $imgs), $p->stock_quantity,
                ];
            }
        });
        $zip->addFromString('productos.csv', Csv::write(self::PRODUCT_HEADER, $prodRows));

        $zip->addFromString('LEEME.txt', $this->readme(count($catRows), count($prodRows), $imageCount));
        $zip->close();

        return $path;
    }

    public function counts(): array
    {
        return ['categorias' => Category::count(), 'productos' => Product::count()];
    }

    private function slug(string $v): string
    {
        return trim(preg_replace('/[^A-Za-z0-9]+/', '-', $v), '-') ?: 'cat';
    }

    private function readme(int $cats, int $prods, int $imgs): string
    {
        $generated = now()->format('Y-m-d H:i');

        return <<<TXT
GEME - Traspaso de catalogo
Generado: {$generated}
Categorias: {$cats} | Productos: {$prods} | Imagenes: {$imgs}

Contenido:
  categorias.csv   Una fila por categoria (separador ;, UTF-8).
  productos.csv    Una fila por producto.
  imagenes/        Fotos referenciadas desde los CSV (columna "imagen" / "imagenes", varias separadas por |; la primera es la principal).

Reglas al importar:
  - Los productos se reconocen por SKU; si no hay SKU, por categoria + nombre.
  - Celda vacia = se conserva el valor actual. Producto nuevo = se usan valores por defecto.
  - Las categorias que no existan se crean. Las imagenes ya existentes no se duplican.
  - Banderas (activo, es_servicio...): si / no.
  - codigos_barras: codigo:etiqueta:multiplicador separados por |
  - atributos_variante: Clave=Valor separados por |
  - Use primero la opcion "Solo simular" para revisar el resultado sin guardar nada.
TXT;
    }
}
