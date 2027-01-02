<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class ProductBarcodeFlowTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Electrónica', 'is_active' => true, 'show_in_catalog' => true]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    public function test_product_store_and_update_normalize_validate_and_audit_barcodes_up_to_50_chars(): void
    {
        $admin = $this->user('admin');
        $longCode = 'GS1-128-01069746206934441727010210LOT998877'; // 43 chars (> 32, <= 50)

        // Crear producto con espacios accidentales y filas vacías
        $this->actingAs($admin)->post('/products', [
            'category_id' => $this->category->id,
            'name' => 'Adaptador USB-C',
            'sku' => 'HNY-0248',
            'price' => 4.31,
            'is_active' => 1,
            'barcodes' => [
                ['barcode' => '  6974620693444  ', 'label' => ' unidad ', 'multiplier' => 1],
                ['barcode' => '   ', 'label' => '', 'multiplier' => 1],
                ['barcode' => " {$longCode} ", 'label' => 'caja', 'multiplier' => 12],
            ],
        ])->assertRedirect(route('products.index'));

        $product = Product::where('sku', 'HNY-0248')->firstOrFail();
        $this->assertSame(
            ['6974620693444', $longCode],
            $product->barcodes()->orderBy('id')->pluck('barcode')->all()
        );
        $this->assertSame(12.0, (float) $product->barcodes()->where('barcode', $longCode)->value('multiplier'));

        // Duplicados dentro del mismo producto (ignorando espacios/mayúsculas) deben fallar validación
        $this->actingAs($admin)->put("/products/{$product->id}", [
            'category_id' => $this->category->id,
            'name' => 'Adaptador USB-C',
            'sku' => 'HNY-0248',
            'price' => 4.31,
            'is_active' => 1,
            'barcodes' => [
                ['barcode' => 'ABC-123', 'label' => 'u1', 'multiplier' => 1],
                ['barcode' => ' abc-123 ', 'label' => 'u2', 'multiplier' => 1],
            ],
        ])->assertSessionHasErrors('barcodes.0.barcode');

        // Otro producto no puede robar el mismo barcode
        $this->actingAs($admin)->post('/products', [
            'category_id' => $this->category->id,
            'name' => 'Otro producto',
            'sku' => 'HNY-9999',
            'price' => 5.00,
            'is_active' => 1,
            'barcodes' => [
                ['barcode' => ' 6974620693444 ', 'label' => 'unidad', 'multiplier' => 1],
            ],
        ])->assertSessionHasErrors('barcodes.0.barcode');

        // Editar barcodes queda registrado en AuditLog
        $this->actingAs($admin)->put("/products/{$product->id}", [
            'category_id' => $this->category->id,
            'name' => 'Adaptador USB-C',
            'sku' => 'HNY-0248',
            'price' => 4.31,
            'is_active' => 1,
            'barcodes' => [
                ['barcode' => '6974620693444', 'label' => 'unidad', 'multiplier' => 1],
            ],
        ])->assertRedirect(route('products.index'));

        $audit = AuditLog::where('action', 'product_updated')->where('entity_id', $product->id)->latest('id')->firstOrFail();
        $this->assertSame(['6974620693444', $longCode], $audit->data_before['barcodes']);
        $this->assertSame(['6974620693444'], $audit->data_after['barcodes']);
    }

    public function test_index_label_catalog_and_pos_render_barcodes_and_modern_qr(): void
    {
        $admin = $this->user('admin');
        $shop = SalesLocation::create(['name' => 'Principal', 'is_active' => true]);
        CashShift::create([
            'user_id' => $admin->id,
            'sales_location_id' => $shop->id,
            'opened_at' => now(),
            'opening_amount' => 0,
            'is_active' => true,
        ]);

        $product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Cargador Rápido',
            'sku' => 'HNY-0100',
            'price' => 12.00,
            'is_active' => true,
            'show_in_catalog' => true,
        ]);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '7590001112223', 'label' => 'unidad', 'multiplier' => 1]);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '7590001112229', 'label' => 'caja', 'multiplier' => 12]);

        // Listado, formularios create/edit y etiqueta muestran correctamente los campos de barcode
        $this->actingAs($admin)->get('/products')
            ->assertOk()
            ->assertSee('7590001112223')
            ->assertSee('+1');

        $this->actingAs($admin)->get('/products/create')
            ->assertOk()
            ->assertSee('barcode-input', false);

        $this->actingAs($admin)->get("/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('7590001112223')
            ->assertSee('7590001112229');

        // Etiqueta individual muestra SKU y Barcode
        $this->actingAs($admin)->get("/products/{$product->id}/label")
            ->assertOk()
            ->assertSee('SKU: HNY-0100')
            ->assertSee('Barcode: 7590001112223');

        // Catálogo público por barcode funciona y muestra el código
        $this->get('/catalogo/barcode/7590001112223')
            ->assertOk()
            ->assertSee('Cargador Rápido')
            ->assertSee('7590001112223');

        // TPV expone los barcodes con multiplicador y ya no usa chart.googleapis.com
        $pos = $this->actingAs($admin)->get('/pos')->assertOk();
        $pos->assertSee('data-barcodes=', false)
            ->assertSee('7590001112229')
            ->assertSee('qrcode.min.js')
            ->assertDontSee('chart.googleapis.com');
    }

    public function test_supplier_invoice_quick_create_stores_barcode_separately_from_sku(): void
    {
        $admin = $this->user('admin');

        $res = $this->actingAs($admin)->postJson(route('supplier-invoices.products.store'), [
            'name' => 'Adaptador de Enchufe',
            'category_id' => $this->category->id,
            'sku' => 'HUG-001',
            'barcode' => ' 6974620693444 ',
            'cost' => 0.25,
            'price' => 0.40,
        ])->assertCreated();

        $product = Product::findOrFail($res->json('product.id'));
        $this->assertSame('HUG-001', $product->sku);
        $this->assertSame('6974620693444', $res->json('product.barcode'));
        $this->assertSame('6974620693444', $product->barcodes()->value('barcode'));

        // Duplicar barcode en creación rápida devuelve 422
        $this->actingAs($admin)->postJson(route('supplier-invoices.products.store'), [
            'name' => 'Otro Adaptador',
            'category_id' => $this->category->id,
            'barcode' => '6974620693444',
        ])->assertStatus(422)->assertJsonValidationErrors('barcode');
    }

    public function test_catalog_csv_export_and_import_handle_barcodes_cleanly(): void
    {
        $admin = $this->user('admin');
        $product = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Cable HDMI 2m',
            'sku' => 'CBL-01',
            'price' => 5.00,
            'is_active' => true,
        ]);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '6974620693444', 'label' => null, 'multiplier' => 1]);
        ProductBarcode::create(['product_id' => $product->id, 'barcode' => '6974620693451', 'label' => 'caja', 'multiplier' => 10]);

        // Exportar CSV: unidad sin etiqueta se exporta limpia (sin ::1) y caja conserva etiqueta:multiplicador
        $csv = $this->actingAs($admin)->get('/catalog/export?format=csv')->assertOk()->getContent();
        $this->assertStringContainsString('6974620693444|6974620693451:caja:10', $csv);
        $this->assertStringNotContainsString('6974620693444::1', $csv);

        // Reimportar un producto sin SKU reconociéndolo por su barcode no duplica el registro
        $noSku = Product::create([
            'category_id' => $this->category->id,
            'name' => 'Enchufe sin SKU',
            'sku' => null,
            'price' => 0.40,
            'is_active' => true,
        ]);
        ProductBarcode::create(['product_id' => $noSku->id, 'barcode' => '7598888777766', 'multiplier' => 1]);

        $tmp = tempnam(sys_get_temp_dir(), 'bc') . '.csv';
        file_put_contents($tmp, "ean;nombre;precio\n7598888777766;Enchufe Actualizado;0.55\n");

        $this->actingAs($admin)
            ->post('/catalog/import', ['file' => new UploadedFile($tmp, 'barcodes.csv', 'text/csv', null, true)])
            ->assertRedirect('/catalog/transfer')
            ->assertSessionHas('catalog_report', fn ($r) => $r['productos_actualizados'] === 1 && $r['productos_creados'] === 0);

        $noSku->refresh();
        $this->assertSame('Enchufe Actualizado', $noSku->name);
        $this->assertEquals(0.55, (float) $noSku->price);

        // Multiplicador inválido (<= 0) reporta error de fila
        $badTmp = tempnam(sys_get_temp_dir(), 'bad') . '.csv';
        file_put_contents($badTmp, "sku;nombre;codigos_barras\nCBL-01;Cable HDMI 2m;7591112223334:caja:0\n");

        $this->actingAs($admin)
            ->post('/catalog/import', ['file' => new UploadedFile($badTmp, 'bad.csv', 'text/csv', null, true)])
            ->assertRedirect('/catalog/transfer')
            ->assertSessionHas('catalog_report', fn ($r) => count($r['errores']) === 1);
    }
}
