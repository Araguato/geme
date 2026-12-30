<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosCategoryFilterTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private SalesLocation $shop;

    protected function setUp(): void
    {
        parent::setUp();

        $this->shop = SalesLocation::create(['name' => 'Tienda Zuata', 'is_active' => true]);
        $this->cashier = User::factory()->create();
        $this->cashier->roles()->attach(Role::firstOrCreate(['name' => 'cajero'])->id);
        CashShift::create([
            'user_id' => $this->cashier->id,
            'sales_location_id' => $this->shop->id,
            'opened_at' => now(),
            'opening_amount' => 0,
            'is_active' => true,
        ]);
    }

    public function test_pos_shows_active_categories_with_short_names_images_and_counts(): void
    {
        $cables = Category::create([
            'name' => 'Tecno · Cables',
            'is_active' => true,
            'image_path' => 'categories/cables.jpg',
        ]);
        $audio = Category::create(['name' => 'Tecno · Audífonos', 'is_active' => true]);
        $empty = Category::create(['name' => 'Categoría Vacía', 'is_active' => true]);
        $inactiveCat = Category::create(['name' => 'Categoría Oculta', 'is_active' => false]);

        Product::create(['category_id' => $cables->id, 'name' => 'Cable USB-C', 'price' => 3.5, 'is_active' => true]);
        Product::create(['category_id' => $cables->id, 'name' => 'Cable Micro USB', 'price' => 2.5, 'is_active' => true]);
        Product::create(['category_id' => $audio->id, 'name' => 'Audífono Jack', 'price' => 4.0, 'is_active' => true]);

        // No vendibles o en categoría inactiva: no deben aparecer ni sumarse
        Product::create(['category_id' => $cables->id, 'name' => 'Cable Inactivo', 'price' => 1.0, 'is_active' => false]);
        Product::create(['category_id' => $empty->id, 'name' => 'Materia Prima', 'price' => 1.0, 'is_active' => true, 'is_raw_material' => true]);
        Product::create(['category_id' => $inactiveCat->id, 'name' => 'Producto Oculto', 'price' => 9.0, 'is_active' => true]);

        $response = $this->actingAs($this->cashier)->get('/pos');

        $response->assertOk()
            ->assertSee('id="pos-categories"', false)
            ->assertSee('data-category-id="' . $cables->id . '"', false)
            ->assertSee('data-category-short="Cables"', false)
            ->assertSee('storage/categories/cables.jpg', false)
            ->assertSee('data-category-id="' . $audio->id . '"', false)
            ->assertSee('data-category-short="Audífonos"', false)
            ->assertDontSee('Categoría Vacía')
            ->assertDontSee('Categoría Oculta')
            ->assertDontSee('Producto Oculto')
            ->assertDontSee('Cable Inactivo');

        $response->assertViewHas('categoryCounts', function ($counts) use ($cables, $audio) {
            return (int) ($counts[$cables->id] ?? 0) === 2
                && (int) ($counts[$audio->id] ?? 0) === 1;
        });
    }

    public function test_pos_groups_shared_prefixes_counts_variants_and_exposes_search_metadata(): void
    {
        $cat1 = Category::create(['name' => 'Tecno · Cables', 'is_active' => true]);
        $cat2 = Category::create(['name' => 'Tecno · Fundas', 'is_active' => true]);
        $cat3 = Category::create(['name' => '3D · Llaveros', 'is_active' => true]);
        $cat4 = Category::create(['name' => '3D · Soportes', 'is_active' => true]);

        Product::create(['category_id' => $cat1->id, 'name' => 'Cable Rápido', 'sku' => 'SKU-001', 'price' => 5.00, 'is_active' => true]);
        Product::create(['category_id' => $cat3->id, 'name' => 'Llavero PLA', 'sku' => 'SKU-3D1', 'price' => 2.00, 'is_active' => true]);
        Product::create(['category_id' => $cat4->id, 'name' => 'Soporte Celular', 'sku' => 'SKU-3D2', 'price' => 4.00, 'is_active' => true]);

        // Producto padre con 2 variantes en Tecno · Fundas: el TPV vende las variantes, no el padre
        $parent = Product::create(['category_id' => $cat2->id, 'name' => 'Funda Silicone', 'price' => 6.00, 'is_active' => true]);
        Product::create([
            'category_id' => $cat2->id,
            'parent_product_id' => $parent->id,
            'name' => 'Funda Silicone',
            'variant_attributes' => ['Color' => 'Negro'],
            'sku' => 'FND-NEG',
            'price' => 6.00,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $cat2->id,
            'parent_product_id' => $parent->id,
            'name' => 'Funda Silicone',
            'variant_attributes' => ['Color' => 'Azul'],
            'sku' => 'FND-AZU',
            'price' => 6.00,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->cashier)->get('/pos');

        $response->assertOk()
            ->assertSee('id="pos-group-pills"', false)
            ->assertSee('data-group="Tecno"', false)
            ->assertSee('data-group="3D"', false)
            ->assertSee('sku-001', false)
            ->assertSee('fnd-neg', false);

        $response->assertViewHas('categoryCounts', function ($counts) use ($cat2) {
            return (int) ($counts[$cat2->id] ?? 0) === 2;
        });
    }

    public function test_pos_moves_cash_shift_closing_to_dedicated_page_and_hides_extra_fields_for_cashier(): void
    {
        $cat = Category::create(['name' => 'General', 'is_active' => true]);
        Product::create(['category_id' => $cat->id, 'name' => 'Producto A', 'price' => 10, 'is_active' => true]);

        // En /pos con turno abierto no aparece el formulario de cierre de caja ni el selector de documento para cajero
        $this->actingAs($this->cashier)->get('/pos')
            ->assertOk()
            ->assertDontSee('name="counted_cash"', false)
            ->assertSee('Caja / Cerrar turno')
            ->assertSee('type="hidden" name="document_kind"', false);

        // El formulario de cierre y desglose viven en /cash-shifts
        $this->actingAs($this->cashier)->get('/cash-shifts')
            ->assertOk()
            ->assertSee('Cierre de caja')
            ->assertSee('name="counted_cash"', false);

        // Admin sí puede elegir documento (Factura / Nota de entrega) y ve el resumen general en /cash-shifts
        $admin = User::factory()->create();
        $admin->roles()->attach(Role::firstOrCreate(['name' => 'admin'])->id);
        CashShift::create([
            'user_id' => $admin->id,
            'sales_location_id' => $this->shop->id,
            'opened_at' => now(),
            'opening_amount' => 50,
            'is_active' => true,
        ]);

        $this->actingAs($admin)->get('/pos')
            ->assertOk()
            ->assertSee('Nota de entrega (sin factura)');

        $this->actingAs($admin)->get('/cash-shifts')
            ->assertOk()
            ->assertSee('Turnos abiertos actualmente');
    }
}
