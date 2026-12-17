<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicCatalogAndMetaFeedTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;
    private Category $catTech;
    private Category $catHome;

    protected function setUp(): void
    {
        parent::setUp();

        $this->warehouse = Warehouse::create([
            'name' => 'Almacén Principal',
            'code' => 'MAIN',
            'is_active' => true,
        ]);

        $this->catTech = Category::create(['name' => 'Tecnología', 'is_active' => true]);
        $this->catHome = Category::create(['name' => 'Hogar', 'is_active' => true]);

        Setting::set('business_name', 'Tienda Quorix');
        Setting::set('business_whatsapp', '584141234567');
        Setting::set('bcv_rate', '940.000000');
        ExchangeRate::create([
            'rate_date' => now()->toDateString(),
            'bs_per_usd' => 940.0000,
            'source' => 'bcv_dolarapi',
        ]);
    }

    private function createProduct(array $attrs): Product
    {
        return Product::create(array_merge([
            'category_id' => $this->catTech->id,
            'name' => 'Producto Demo',
            'price' => 10.00,
            'is_active' => true,
            'is_raw_material' => false,
            'is_stock_tracked' => true,
            'is_prepared' => false,
        ], $attrs));
    }

    public function test_public_catalog_shows_open_graph_bcv_bs_reference_availability_and_sku_search(): void
    {
        $inStock = $this->createProduct([
            'name' => 'Auricular Bluetooth',
            'sku' => 'AUR-99',
            'description' => 'Sonido HD con estuche de carga',
            'price' => 25.00,
        ]);
        StockItem::create(['product_id' => $inStock->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 8]);

        $onOrder = $this->createProduct([
            'category_id' => $this->catHome->id,
            'name' => 'Cafetera Italiana',
            'sku' => 'CAF-10',
            'price' => 30.00,
            'is_stock_tracked' => false,
        ]);

        $this->get('/catalogo')
            ->assertOk()
            ->assertSee('property="og:title"', false)
            ->assertSee('property="og:image"', false)
            ->assertSee('Tienda Quorix')
            ->assertSee('Auricular Bluetooth')
            ->assertSee('Ref. Bs 23.500,00')
            ->assertSee('Disponible')
            ->assertSee('Bajo pedido')
            ->assertSee('Compartir / QR');

        // Búsqueda por SKU en /catalogo
        $this->get('/catalogo?search=AUR-99')
            ->assertOk()
            ->assertSee('Auricular Bluetooth')
            ->assertDontSee('Cafetera Italiana');

        // Ficha de producto con Open Graph de tipo product
        $this->get("/catalogo/{$inStock->id}")
            ->assertOk()
            ->assertSee('property="og:type" content="product"', false)
            ->assertSee('property="product:price:amount" content="25.00"', false)
            ->assertSee('property="product:price:currency" content="USD"', false)
            ->assertSee('Bs 23.500,00')
            ->assertSee('Agregar al pedido');

        // Filtro por categoría en /pedido
        $this->get('/pedido?category_id=' . $this->catHome->id)
            ->assertOk()
            ->assertSee('Cafetera Italiana')
            ->assertSee('Ref. Bs 28.200,00')
            ->assertDontSee('Auricular Bluetooth');
    }

    public function test_meta_whatsapp_catalog_csv_feed_follows_spec_and_supports_variants_and_ves(): void
    {
        // Producto simple en stock
        $inStock = $this->createProduct([
            'name' => 'Cargador Rápido',
            'sku' => 'CHG-01',
            'description' => '<p>Carga rápida <b>30W</b></p>',
            'price' => 15.00,
        ]);
        StockItem::create(['product_id' => $inStock->id, 'warehouse_id' => $this->warehouse->id, 'quantity' => 5]);

        // Producto agotado
        $this->createProduct([
            'name' => 'Cable Agotado',
            'sku' => 'CAB-00',
            'price' => 5.00,
        ]);

        // Producto bajo pedido (sin control de stock, p. ej. de proveedor)
        $this->createProduct([
            'category_id' => $this->catHome->id,
            'name' => 'Licuadora Proveedor',
            'sku' => 'LIC-PRO',
            'price' => 40.00,
            'is_stock_tracked' => false,
        ]);

        // Producto padre con variante
        $parent = $this->createProduct([
            'name' => 'Funda Silicona',
            'price' => 0,
        ]);
        $variant = $this->createProduct([
            'parent_product_id' => $parent->id,
            'name' => 'Funda Silicona',
            'sku' => 'FND-AZUL',
            'price' => 8.50,
            'variant_attributes' => ['Color' => 'Azul'],
            'is_stock_tracked' => false,
        ]);

        // Materia prima e inactivo (no deben aparecer en el feed)
        $this->createProduct(['name' => 'Insumo Secreto', 'sku' => 'RAW-1', 'price' => 2.00, 'is_raw_material' => true]);
        $this->createProduct(['name' => 'Descontinuado', 'sku' => 'OFF-1', 'price' => 9.00, 'is_active' => false]);

        $response = $this->get('/catalogo/feed/meta.csv');
        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $lines = array_values(array_filter(preg_split("/\r\n|\n|\r/", trim($response->getContent()))));
        $headers = str_getcsv($lines[0]);
        $this->assertSame([
            'id', 'title', 'description', 'availability', 'condition', 'price',
            'link', 'image_link', 'brand', 'item_group_id', 'additional_image_link', 'product_type',
        ], $headers);

        $rowsById = [];
        foreach (array_slice($lines, 1) as $line) {
            $row = array_combine($headers, str_getcsv($line));
            $rowsById[$row['id']] = $row;
        }

        // Debe tener exactamente los 4 artículos vendibles (y ni el padre, ni materia prima, ni inactivo)
        $this->assertCount(4, $rowsById);
        $this->assertArrayNotHasKey('RAW-1', $rowsById);
        $this->assertArrayNotHasKey('OFF-1', $rowsById);

        $this->assertSame('in stock', $rowsById['CHG-01']['availability']);
        $this->assertSame('15.00 USD', $rowsById['CHG-01']['price']);
        $this->assertSame('Carga rápida 30W', $rowsById['CHG-01']['description']);
        $this->assertSame('Tienda Quorix', $rowsById['CHG-01']['brand']);

        $this->assertSame('out of stock', $rowsById['CAB-00']['availability']);
        $this->assertSame('available for order', $rowsById['LIC-PRO']['availability']);
        $this->assertSame('Hogar', $rowsById['LIC-PRO']['product_type']);

        $this->assertSame('GRP-' . $parent->id, $rowsById['FND-AZUL']['item_group_id']);
        $this->assertStringContainsString('Azul', $rowsById['FND-AZUL']['title']);
        $this->assertStringEndsWith('/catalogo/' . $parent->id, $rowsById['FND-AZUL']['link']);

        // Modo VES con descarga
        $vesResponse = $this->get('/catalogo/feed/meta.csv?currency=VES&download=1');
        $vesResponse->assertOk();
        $this->assertStringContainsString('attachment;', (string) $vesResponse->headers->get('Content-Disposition'));
        $this->assertStringContainsString('14100.00 VES', $vesResponse->getContent());
    }

    public function test_catalog_transfer_page_shows_meta_whatsapp_feed_controls(): void
    {
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'])->id);

        $this->actingAs($admin)
            ->get(route('catalog.transfer'))
            ->assertOk()
            ->assertSee('WhatsApp Business')
            ->assertSee('/catalogo/feed/meta.csv');
    }
}
