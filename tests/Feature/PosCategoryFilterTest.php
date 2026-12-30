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

    protected function setUp(): void
    {
        parent::setUp();

        $shop = SalesLocation::create(['name' => 'Tienda Zuata', 'is_active' => true]);
        $this->cashier = User::factory()->create();
        $this->cashier->roles()->attach(Role::firstOrCreate(['name' => 'cajero'])->id);
        CashShift::create([
            'user_id' => $this->cashier->id,
            'sales_location_id' => $shop->id,
            'opened_at' => now(),
            'opening_amount' => 0,
            'is_active' => true,
        ]);
    }

    public function test_pos_shows_active_categories_with_sellable_products_and_counts(): void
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
            ->assertSee('Tecno · Cables')
            ->assertSee('storage/categories/cables.jpg', false)
            ->assertSee('data-category-id="' . $audio->id . '"', false)
            ->assertSee('Tecno · Audífonos')
            ->assertDontSee('Categoría Vacía')
            ->assertDontSee('Categoría Oculta')
            ->assertDontSee('Producto Oculto')
            ->assertDontSee('Cable Inactivo');

        $response->assertViewHas('categoryCounts', function ($counts) use ($cables, $audio) {
            return (int) ($counts[$cables->id] ?? 0) === 2
                && (int) ($counts[$audio->id] ?? 0) === 1;
        });
    }

    public function test_pos_categories_count_variants_and_expose_search_metadata_and_toggle(): void
    {
        $categories = [];
        for ($i = 1; $i <= 9; $i++) {
            $cat = Category::create(['name' => "Cat {$i}", 'is_active' => true]);
            $categories[] = $cat;
            Product::create([
                'category_id' => $cat->id,
                'name' => "Producto {$i}",
                'sku' => "SKU-00{$i}",
                'price' => 5.00,
                'is_active' => true,
            ]);
        }

        // Producto padre con 2 variantes en Cat 1: el TPV vende las variantes, no el padre
        $parent = Product::create([
            'category_id' => $categories[0]->id,
            'name' => 'Funda Silicone',
            'price' => 6.00,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $categories[0]->id,
            'parent_product_id' => $parent->id,
            'name' => 'Funda Silicone',
            'variant_attributes' => ['Color' => 'Negro'],
            'sku' => 'FND-NEG',
            'price' => 6.00,
            'is_active' => true,
        ]);
        Product::create([
            'category_id' => $categories[0]->id,
            'parent_product_id' => $parent->id,
            'name' => 'Funda Silicone',
            'variant_attributes' => ['Color' => 'Azul'],
            'sku' => 'FND-AZU',
            'price' => 6.00,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->cashier)->get('/pos');

        $response->assertOk()
            ->assertSee('id="pos-categories-toggle"', false)
            ->assertSee('sku-001', false)
            ->assertSee('fnd-neg', false)
            ->assertDontSee('Sin categoría');

        $response->assertViewHas('categoryCounts', function ($counts) use ($categories) {
            // Producto 1 + 2 variantes = 3 (no 4)
            return (int) ($counts[$categories[0]->id] ?? 0) === 3;
        });
    }
}
