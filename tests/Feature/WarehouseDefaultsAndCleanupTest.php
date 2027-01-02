<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\Location;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WarehouseDefaultsAndCleanupTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    public function test_production_seed_only_creates_main_general_and_default_sales_location(): void
    {
        putenv('GEME_SEED_DEMO_DATA=false');
        $_ENV['GEME_SEED_DEMO_DATA'] = 'false';
        $_SERVER['GEME_SEED_DEMO_DATA'] = 'false';

        try {
            $this->seed(DatabaseSeeder::class);
            $this->seed(DatabaseSeeder::class);
        } finally {
            putenv('GEME_SEED_DEMO_DATA');
            unset($_ENV['GEME_SEED_DEMO_DATA'], $_SERVER['GEME_SEED_DEMO_DATA']);
        }

        $main = Warehouse::where('code', 'MAIN')->sole();
        $this->assertSame(['GEN'], Location::where('warehouse_id', $main->id)->pluck('code')->all());
        $this->assertDatabaseMissing('locations', ['code' => 'C-5']);
        $this->assertDatabaseMissing('locations', ['code' => 'A-3-12']);
        $this->assertDatabaseMissing('locations', ['code' => 'VITRINA-P']);

        $salesLocation = SalesLocation::sole();
        $this->assertSame('Principal', $salesLocation->name);
        $this->assertSame($main->id, $salesLocation->warehouse_id);
    }

    public function test_cleanup_migration_removes_unused_demo_locations_and_links_sole_warehouse(): void
    {
        $main = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);
        $gen = Location::create(['warehouse_id' => $main->id, 'code' => 'GEN', 'name' => 'General', 'is_active' => true]);
        $unusedDemo = Location::create(['warehouse_id' => $main->id, 'code' => 'C-5', 'name' => 'Cajón C-5', 'is_active' => true]);
        $usedDemo = Location::create(['warehouse_id' => $main->id, 'code' => 'VITRINA-P', 'name' => 'Vitrina principal', 'is_active' => true]);
        $custom = Location::create(['warehouse_id' => $main->id, 'code' => 'TALLER', 'name' => 'Taller 3D', 'is_active' => true]);

        $category = Category::create(['name' => 'Filamentos', 'is_active' => true]);
        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'PLA Negro',
            'price' => 20,
            'warehouse_id' => $main->id,
            'location_id' => $usedDemo->id,
            'is_active' => true,
        ]);
        StockItem::create([
            'product_id' => $product->id,
            'warehouse_id' => $main->id,
            'location_id' => $usedDemo->id,
            'quantity' => 5,
        ]);

        $shop = SalesLocation::create(['name' => 'Tienda', 'warehouse_id' => null, 'is_active' => true]);

        $migration = require database_path('migrations/2026_12_30_000000_clean_demo_locations_and_assign_default_warehouse.php');
        $migration->up();

        $this->assertDatabaseHas('locations', ['id' => $gen->id]);
        $this->assertDatabaseHas('locations', ['id' => $custom->id]);
        $this->assertDatabaseHas('locations', ['id' => $usedDemo->id]);
        $this->assertDatabaseMissing('locations', ['id' => $unusedDemo->id]);
        $this->assertSame($main->id, $shop->fresh()->warehouse_id);
    }

    public function test_cleanup_migration_does_not_guess_warehouse_when_multiple_exist(): void
    {
        Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);
        Warehouse::create(['code' => 'SEC', 'name' => 'Sucursal 2', 'is_active' => true]);
        $shop = SalesLocation::create(['name' => 'Caja sin depósito', 'warehouse_id' => null, 'is_active' => true]);

        $migration = require database_path('migrations/2026_12_30_000000_clean_demo_locations_and_assign_default_warehouse.php');
        $migration->up();

        $this->assertNull($shop->fresh()->warehouse_id);
    }

    public function test_single_warehouse_pos_defaults_to_sole_warehouse_without_warning(): void
    {
        $cashier = $this->user('cajero');
        $main = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);
        $shop = SalesLocation::create(['name' => 'Tienda', 'warehouse_id' => null, 'is_active' => true]);
        CashShift::create([
            'user_id' => $cashier->id,
            'sales_location_id' => $shop->id,
            'opened_at' => now(),
            'opening_amount' => 0,
            'is_active' => true,
        ]);

        $response = $this->actingAs($cashier)->get('/pos')->assertOk();

        $this->assertSame($main->id, $response->viewData('shopWarehouseId'));
        $response->assertDontSee('no tiene depósito asignado');
    }

    public function test_sales_location_and_location_create_forms_preselect_main_warehouse(): void
    {
        $admin = $this->user('admin');
        $other = Warehouse::create(['code' => 'A-OTRO', 'name' => 'Bodega A', 'is_active' => true]);
        $main = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);

        $this->actingAs($admin)->get('/admin/sales-locations/create')
            ->assertOk()
            ->assertSee('<option value="' . $main->id . '" selected', false);

        $this->actingAs($admin)->get('/locations/create')
            ->assertOk()
            ->assertSee('<option value="' . $main->id . '" selected', false);

        $this->actingAs($admin)->get('/locations/create?warehouse_id=' . $other->id)
            ->assertOk()
            ->assertSee('<option value="' . $other->id . '" selected', false);
    }

    public function test_warehouses_index_lists_locations_and_allows_deleting_from_there(): void
    {
        $admin = $this->user('admin');
        $main = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);
        $gen = Location::create(['warehouse_id' => $main->id, 'code' => 'GEN', 'name' => 'General', 'is_active' => true]);
        $extra = Location::create(['warehouse_id' => $main->id, 'code' => 'EST-1', 'name' => 'Estante 1', 'is_active' => true]);

        $this->actingAs($admin)->get('/warehouses')
            ->assertOk()
            ->assertSee('Almacén principal')
            ->assertSee('GEN')
            ->assertSee('General')
            ->assertSee('EST-1')
            ->assertSee('Estante 1')
            ->assertSee(route('locations.create', ['warehouse_id' => $main->id]), false);

        $this->actingAs($admin)->delete('/locations/' . $extra->id, ['redirect_to' => 'warehouses'])
            ->assertRedirect(route('warehouses.index'));

        $this->assertDatabaseMissing('locations', ['id' => $extra->id]);
        $this->assertDatabaseHas('locations', ['id' => $gen->id]);
    }

    public function test_product_preserves_selected_warehouse_even_without_sublocation(): void
    {
        $admin = $this->user('admin');
        $category = Category::create(['name' => 'Varios', 'is_active' => true]);
        $main = Warehouse::create(['code' => 'MAIN', 'name' => 'Almacén principal', 'is_active' => true]);

        $this->actingAs($admin)->post('/products', [
            'category_id' => $category->id,
            'name' => 'Filamento PETG',
            'price' => 18,
            'warehouse_id' => $main->id,
            'location_id' => '',
        ])->assertRedirect('/products');

        $this->assertDatabaseHas('products', [
            'name' => 'Filamento PETG',
            'warehouse_id' => $main->id,
            'location_id' => null,
        ]);
    }

    public function test_creating_a_warehouse_automatically_creates_its_general_location_and_product_forms_bind_location_filters(): void
    {
        $admin = $this->user('admin');
        $category = Category::create(['name' => 'Electrónica', 'is_active' => true]);

        $this->actingAs($admin)->post('/warehouses', [
            'code' => 'MCY',
            'name' => 'Cosmonauta',
            'address' => 'Centro Comercial La Estación',
            'is_active' => 1,
        ])->assertRedirect(route('warehouses.index'));

        $warehouse = Warehouse::where('code', 'MCY')->sole();
        $location = Location::where('warehouse_id', $warehouse->id)->sole();
        $this->assertSame('MCY-GEN', $location->code);
        $this->assertSame('General', $location->name);
        $this->assertTrue((bool) $location->is_active);

        $product = Product::create([
            'category_id' => $category->id,
            'name' => 'Soporte Celular',
            'price' => 5,
            'is_active' => true,
        ]);

        // Los formularios de producto exponen la nueva ubicación y enlazan el filtro sin ReferenceError
        $this->actingAs($admin)->get("/products/{$product->id}/edit")
            ->assertOk()
            ->assertSee('Cosmonauta')
            ->assertSee('General (Cosmonauta)')
            ->assertSee('window.filterProductLocations = filterProductLocations;', false)
            ->assertDontSee('onchange="filterProductLocations()"', false);

        $this->actingAs($admin)->get('/products/create')
            ->assertOk()
            ->assertSee('General (Cosmonauta)')
            ->assertSee('window.filterProductLocations = filterProductLocations;', false)
            ->assertDontSee('onchange="filterProductLocations()"', false);

        // Asignar la ubicación del depósito nuevo al producto funciona
        $this->actingAs($admin)->put("/products/{$product->id}", [
            'category_id' => $category->id,
            'name' => 'Soporte Celular',
            'price' => 5,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
            'is_active' => 1,
        ])->assertRedirect(route('products.index'));

        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'warehouse_id' => $warehouse->id,
            'location_id' => $location->id,
        ]);
    }
}
