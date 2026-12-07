<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CatalogTransferTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    protected function user(string $role): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $u;
    }

    protected function zip(string $products, ?string $categories = null, array $files = []): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'ct') . '.zip';
        $z = new ZipArchive();
        $z->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $z->addFromString('productos.csv', $products);
        if ($categories !== null) {
            $z->addFromString('categorias.csv', $categories);
        }
        foreach ($files as $name => $bytes) {
            $z->addFromString($name, $bytes);
        }
        $z->close();

        return new UploadedFile($path, 'catalogo.zip', 'application/zip', null, true);
    }

    public function test_only_admin_can_use_it(): void
    {
        $this->actingAs($this->user('cashier'))->get('/catalog/transfer')->assertForbidden();
        $this->actingAs($this->user('cashier'))->get('/catalog/export')->assertForbidden();
    }

    public function test_dry_run_saves_nothing(): void
    {
        Storage::fake('public');
        $csv = "sku;nombre;categoria;precio\nA1;Cafe;Bebidas;2,50\n";
        $this->actingAs($this->user('admin'))
            ->post('/catalog/import', ['file' => $this->zip($csv), 'dry_run' => 1])
            ->assertRedirect('/catalog/transfer')
            ->assertSessionHas('catalog_report', fn ($r) => $r['productos_creados'] === 1 && $r['simulacion'] === true);

        $this->assertSame(0, Product::count());
        $this->assertSame(0, Category::count());
    }

    public function test_import_creates_updates_and_keeps_blank_cells(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin');
        $csv = "sku;nombre;categoria;precio;costo\nA1;Cafe;Bebidas;2,50;1\n";
        $this->actingAs($admin)->post('/catalog/import', ['file' => $this->zip($csv)])->assertSessionHasNoErrors();

        $p = Product::where('sku', 'A1')->first();
        $this->assertEquals(2.5, (float) $p->price);
        $this->assertSame('Bebidas', $p->category->name);

        // segunda carga: precio vacío = se conserva; costo nuevo = se actualiza
        $csv2 = "sku;nombre;categoria;precio;costo\nA1;Cafe Grande;Bebidas;;1,75\n";
        $this->actingAs($admin)->post('/catalog/import', ['file' => $this->zip($csv2)]);

        $p->refresh();
        $this->assertSame('Cafe Grande', $p->name);
        $this->assertEquals(2.5, (float) $p->price);
        $this->assertEquals(1.75, (float) $p->cost);
        $this->assertSame(1, Product::count());
        $this->assertSame(1, Category::count());
    }

    public function test_bad_row_is_reported_and_others_continue(): void
    {
        Storage::fake('public');
        $csv = "sku;nombre;precio\nA1;Bueno;5\nA2;Malo;abc\n";
        $this->actingAs($this->user('admin'))
            ->post('/catalog/import', ['file' => $this->zip($csv)])
            ->assertSessionHas('catalog_report', fn ($r) => $r['productos_creados'] === 1 && count($r['errores']) === 1);

        $this->assertNotNull(Product::where('sku', 'A1')->first());
        $this->assertNull(Product::where('sku', 'A2')->first());
    }

    public function test_images_are_imported_once_even_if_repeated(): void
    {
        Storage::fake('public');
        $png = base64_decode(self::PNG);
        $csv = "sku;nombre;imagenes\nA1;Uno;imagenes/productos/a.png\nA2;Dos;imagenes/productos/b.png\n";
        $this->actingAs($this->user('admin'))->post('/catalog/import', [
            'file' => $this->zip($csv, null, ['imagenes/productos/a.png' => $png, 'imagenes/productos/b.png' => $png]),
        ]);

        $this->assertSame(2, ProductImage::count());
        $this->assertCount(1, Storage::disk('public')->files('products'));
        $this->assertTrue((bool) Product::where('sku', 'A1')->first()->images()->first()->is_main);
    }

    public function test_fake_image_and_path_traversal_are_rejected(): void
    {
        Storage::fake('public');
        $csv = "sku;nombre;imagenes\nA1;Uno;imagenes/productos/x.png|../../etc/passwd\n";
        $this->actingAs($this->user('admin'))->post('/catalog/import', [
            'file' => $this->zip($csv, null, ['imagenes/productos/x.png' => '<?php echo 1;']),
        ])->assertSessionHas('catalog_report', fn ($r) => $r['imagenes'] === 0 && count($r['avisos']) >= 1);

        $this->assertSame(0, ProductImage::count());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_export_then_import_round_trip(): void
    {
        Storage::fake('public');
        $admin = $this->user('admin');
        $cat = Category::create(['name' => 'Dulces', 'is_active' => true]);
        $p = Product::create(['name' => '=SUMA(1)', 'sku' => 'D1', 'category_id' => $cat->id, 'price' => 3.2, 'is_active' => true]);
        Storage::disk('public')->put('products/x.png', base64_decode(self::PNG));
        ProductImage::create(['product_id' => $p->id, 'path' => 'products/x.png', 'original_name' => 'x.png', 'is_main' => true, 'sort_order' => 1]);

        $res = $this->actingAs($admin)->get('/catalog/export');
        $res->assertOk();
        $file = $res->baseResponse->getFile()->getPathname();

        $z = new ZipArchive();
        $z->open($file);
        $this->assertStringContainsString("'=SUMA(1)", $z->getFromName('productos.csv'));
        $this->assertNotFalse($z->locateName('LEEME.txt'));
        $z->close();

        // Importar a "otra tienda" (base vacía)
        ProductImage::query()->delete();
        Product::query()->delete();
        Category::query()->delete();
        Storage::fake('public');

        $copy = tempnam(sys_get_temp_dir(), 'rt') . '.zip';
        copy($file, $copy);
        $this->actingAs($admin)->post('/catalog/import', ['file' => new UploadedFile($copy, 'c.zip', 'application/zip', null, true)]);

        $q = Product::where('sku', 'D1')->first();
        $this->assertSame('=SUMA(1)', $q->name);
        $this->assertSame('Dulces', $q->category->name);
        $this->assertEquals(3.2, (float) $q->price);
        $this->assertSame(1, $q->images()->count());
        $this->assertTrue(AuditLog::where('action', 'catalog.import')->exists());
    }
}
