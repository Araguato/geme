<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Location;
use App\Models\Order;
use App\Models\Print3dPrinter;
use App\Models\Product;
use App\Models\Recipe;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use App\Services\Print3dService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class Print3dModuleTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    private function createFilamentKg(string $name = 'PLA Negro 1kg', float $kgStock = 2.0, float $costPerKg = 22.0): Product
    {
        $cat = Category::firstOrCreate(['name' => 'Filamentos'], ['is_active' => true]);
        $kg = Unit::firstOrCreate(['code' => 'KG'], ['name' => 'Kilogramo', 'category' => 'peso', 'is_active' => true]);
        $wh = Warehouse::firstOrCreate(['code' => 'MAIN'], ['name' => 'Almacén principal', 'is_active' => true]);
        $loc = Location::firstOrCreate(['warehouse_id' => $wh->id, 'code' => 'GEN'], ['name' => 'General', 'is_active' => true]);

        $product = Product::create([
            'category_id' => $cat->id,
            'name' => $name,
            'price' => 30,
            'cost' => $costPerKg,
            'is_active' => true,
            'is_raw_material' => true,
            'is_stock_tracked' => true,
            'stock_unit_id' => $kg->id,
            'default_unit' => 'KG',
            'warehouse_id' => $wh->id,
            'location_id' => $loc->id,
        ]);

        StockItem::create([
            'product_id' => $product->id,
            'warehouse_id' => $wh->id,
            'location_id' => $loc->id,
            'unit_id' => $kg->id,
            'unit' => 'KG',
            'quantity' => $kgStock,
            'average_cost' => $costPerKg,
        ]);
        InventoryService::syncStockQuantity($product);

        return $product;
    }

    public function test_module_is_disabled_by_default_and_hidden_from_navigation(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->get('/impresion-3d/calculadora')->assertNotFound();
        $this->actingAs($admin)->get('/dashboard')
            ->assertOk()
            ->assertDontSee('Calculadora 3D');
    }

    public function test_admin_can_configure_module_and_manage_printers(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->post('/settings/print3d', [
            'enabled' => '1',
            'electricity_mode' => 'monthly',
            'monthly_electricity_usd' => 30,
            'monthly_print_hours' => 200,
            'kwh_price_usd' => 0.15,
            'prep_hourly_rate' => 4,
            'post_hourly_rate' => 5,
            'default_failure_percent' => 12,
            'default_markup_percent' => 60,
            'default_packaging_usd' => 0.25,
            'whatsapp_header' => 'Presupuesto Protolab3DAragua',
        ])->assertRedirect(route('settings.print3d.edit'));

        $this->assertTrue(Print3dService::enabled());

        $this->actingAs($admin)->post('/settings/print3d/printers', [
            'name' => 'Bambu Lab A1',
            'technology' => 'fdm',
            'purchase_price' => 480,
            'amortization_months' => 24,
            'daily_usage_hours' => 6,
            'power_watts' => 130,
            'monthly_maintenance' => 6,
            'default_failure_percent' => 10,
            'is_active' => '1',
        ])->assertRedirect(route('settings.print3d.edit'));

        $printer = Print3dPrinter::where('name', 'Bambu Lab A1')->sole();
        $this->assertEquals(130, $printer->power_watts);

        $this->actingAs($admin)->put('/settings/print3d/printers/' . $printer->id, [
            'name' => 'Bambu Lab A1 Combo',
            'technology' => 'fdm',
            'purchase_price' => 540,
            'amortization_months' => 24,
            'daily_usage_hours' => 6,
            'power_watts' => 140,
            'monthly_maintenance' => 8,
            'default_failure_percent' => 10,
            'is_active' => '1',
        ])->assertRedirect(route('settings.print3d.edit'));

        $this->assertDatabaseHas('print3d_printers', ['id' => $printer->id, 'name' => 'Bambu Lab A1 Combo', 'power_watts' => 140]);

        $this->actingAs($admin)->get('/impresion-3d/calculadora')
            ->assertOk()
            ->assertSee('Bambu Lab A1 Combo');

        $this->actingAs($admin)->delete('/settings/print3d/printers/' . $printer->id)
            ->assertRedirect(route('settings.print3d.edit'));
        $this->assertDatabaseMissing('print3d_printers', ['id' => $printer->id]);
    }

    public function test_role_access_for_calculator_and_inventory_actions(): void
    {
        Setting::set('print3d_enabled', '1');

        $vendedor = $this->user('vendedor');
        $cajero = $this->user('cajero');

        $this->actingAs($vendedor)->get('/impresion-3d/calculadora')->assertOk();
        $this->actingAs($vendedor)->get('/settings/print3d')->assertForbidden();
        $this->actingAs($vendedor)->post('/impresion-3d/guardar-producto', [])->assertForbidden();
        $this->actingAs($vendedor)->post('/impresion-3d/descontar-stock', [])->assertForbidden();

        $this->actingAs($cajero)->get('/impresion-3d/calculadora')->assertForbidden();
    }

    public function test_cost_calculation_supports_venezuela_monthly_kwh_and_none_modes(): void
    {
        $filament = $this->createFilamentKg('PLA Negro', 2.0, 22.0);
        $printer = Print3dPrinter::create([
            'name' => 'Ender 3',
            'technology' => 'fdm',
            'purchase_price' => 360,     // 360 / (12 * 30 * 5 = 1800h) = $0.20/h
            'amortization_months' => 12,
            'daily_usage_hours' => 5,    // 150 h/mes
            'power_watts' => 150,
            'monthly_maintenance' => 15, // 15 / 150h = $0.10/h
            'default_failure_percent' => 10,
            'is_active' => true,
        ]);

        $service = app(Print3dService::class);
        $input = [
            'batch_qty' => 1,
            'print_hours' => 2,
            'print_minutes' => 0,
            'failure_percent' => 10,
            'markup_percent' => 50,
            'prep_minutes' => 15,
            'prep_hourly_rate' => 4,
            'post_minutes' => 15,
            'post_hourly_rate' => 4,
            'packaging_usd' => 0.5,
            'other_usd' => 0,
            'materials' => [['product_id' => $filament->id, 'grams' => 100]],
            'extras' => [['name' => 'Imán', 'quantity' => 2, 'unit_cost' => 0.5]],
        ];

        // Modo Venezuela mensual: $30 / 200h = $0.15/h -> 2h = $0.30
        $monthly = $service->calculate($input, $printer, [
            'electricity_mode' => 'monthly',
            'monthly_electricity_usd' => 30,
            'monthly_print_hours' => 200,
        ]);

        $this->assertEquals(2.20, round($monthly['material_net_cost'], 2));
        $this->assertEquals(0.22, round($monthly['wastage_cost'], 2));
        $this->assertEquals(0.30, round($monthly['electricity_cost'], 2));
        $this->assertEquals(0.40, round($monthly['depreciation_cost'], 2));
        $this->assertEquals(0.20, round($monthly['maintenance_cost'], 2));
        $this->assertEquals(2.00, round($monthly['labor_total_cost'], 2));
        $this->assertEquals(1.50, round($monthly['extras_total_cost'], 2));
        // Total = 2.42 + 0.90 + 2.00 + 1.50 = 6.82; +50% = 10.23
        $this->assertEquals(6.82, round($monthly['total_cost'], 2));
        $this->assertEquals(10.23, $monthly['suggested_unit_price']);

        // Modo kWh: 150W * 2h * $0.20 = $0.06
        $kwh = $service->calculate($input, $printer, [
            'electricity_mode' => 'kwh',
            'kwh_price_usd' => 0.20,
        ]);
        $this->assertEquals(0.06, round($kwh['electricity_cost'], 2));

        // Modo sin electricidad
        $none = $service->calculate($input, $printer, ['electricity_mode' => 'none']);
        $this->assertEquals(0.0, $none['electricity_cost']);
    }

    public function test_saving_product_creates_prepared_product_and_recipe_that_deducts_filament_on_sale(): void
    {
        Setting::set('print3d_enabled', '1');
        $admin = $this->user('admin');
        $filament = $this->createFilamentKg('PLA Blanco', 2.0, 20.0);
        $category = Category::create(['name' => 'Piezas 3D', 'is_active' => true]);

        $this->actingAs($admin)->post('/impresion-3d/guardar-producto', [
            'category_id' => $category->id,
            'product_name' => 'Soporte Celular 3D',
            'sku' => '3D-SOP-01',
            'batch_qty' => 1,
            'print_hours' => 1,
            'print_minutes' => 30,
            'failure_percent' => 10,
            'markup_percent' => 50,
            'prep_minutes' => 10,
            'prep_hourly_rate' => 3,
            'post_minutes' => 5,
            'post_hourly_rate' => 3,
            'packaging_usd' => 0.25,
            'final_price' => 6.00,
            'show_in_catalog' => '1',
            'materials' => [
                ['product_id' => $filament->id, 'grams' => 100],
            ],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $product = Product::where('sku', '3D-SOP-01')->firstOrFail();
        $this->assertTrue($product->is_prepared);
        $this->assertTrue($product->is_stock_tracked);
        $this->assertEquals(6.00, (float) $product->price);

        $recipe = Recipe::with('items')->where('product_id', $product->id)->firstOrFail();
        $item = $recipe->items->sole();
        $this->assertSame($filament->id, $item->component_product_id);
        $this->assertEquals(0.1, (float) $item->quantity); // 100 g = 0.1 kg
        $this->assertEquals(10.0, (float) $item->wastage_percent);

        // Vender 1 unidad debe descontar 0.11 kg (100 g + 10% merma) del filamento
        $order = Order::create([
            'order_number' => 'ORD-3D-1',
            'user_id' => $admin->id,
            'type' => 'pos',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 6,
            'tax' => 0,
            'discount' => 0,
            'total' => 6,
        ]);

        InventoryService::consumeSaleItem($product, 1, null, null, $order, $admin->id);

        $this->assertEquals(1.89, round((float) $filament->fresh()->stock_quantity, 3));
    }

    public function test_direct_stock_deduction_records_production_and_waste_and_rejects_shortage(): void
    {
        Setting::set('print3d_enabled', '1');
        $admin = $this->user('admin');
        $filament = $this->createFilamentKg('PETG Rojo', 0.5, 25.0); // 500 g

        // Consumo personalizado: 150 g -> 0.15 kg
        $this->actingAs($admin)->post('/impresion-3d/descontar-stock', [
            'deduct_mode' => 'production',
            'deduct_notes' => 'Engranaje cliente',
            'failure_percent' => 10,
            'materials' => [['product_id' => $filament->id, 'grams' => 150]],
        ])->assertRedirect(route('print3d.calculator'))->assertSessionHas('success');

        $this->assertEquals(0.35, round((float) $filament->fresh()->stock_quantity, 3));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $filament->id,
            'reason' => 'self_consumption',
            'category' => 'autoconsumo',
        ]);

        // Impresión fallida (merma): 100 g -> 0.10 kg
        $this->actingAs($admin)->post('/impresion-3d/descontar-stock', [
            'deduct_mode' => 'waste',
            'deduct_notes' => 'Corte eléctrico',
            'materials' => [['product_id' => $filament->id, 'grams' => 100]],
        ])->assertRedirect(route('print3d.calculator'))->assertSessionHas('success');

        $this->assertEquals(0.25, round((float) $filament->fresh()->stock_quantity, 3));
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $filament->id,
            'reason' => 'waste',
            'category' => 'merma',
        ]);

        // Intentar descontar más de lo disponible (500 g > 250 g) se rechaza sin tocar el stock
        $this->actingAs($admin)->post('/impresion-3d/descontar-stock', [
            'deduct_mode' => 'production',
            'materials' => [['product_id' => $filament->id, 'grams' => 500]],
        ])->assertSessionHasErrors('materials');

        $this->assertEquals(0.25, round((float) $filament->fresh()->stock_quantity, 3));
    }

    public function test_slicer_parser_reads_gcode_and_3mf_files(): void
    {
        Setting::set('print3d_enabled', '1');
        $admin = $this->user('admin');
        $service = app(Print3dService::class);

        // OrcaSlicer / Bambu / PrusaSlicer gcode
        $orca = "; generated by OrcaSlicer 2.1.0\n; total filament used [g] = 82.45\n; estimated printing time (normal mode) = 4h 35m 12s\nG28\n";
        $parsedOrca = $service->parseSlicerMetadataText($orca, 'soporte.gcode');
        $this->assertTrue($parsedOrca['found']);
        $this->assertSame(4, $parsedOrca['hours']);
        $this->assertSame(35, $parsedOrca['minutes']);
        $this->assertEquals(82.45, $parsedOrca['grams']);

        // Creality Print / Creality OS gcode (segundos decimales y Filament Weight sin "g")
        $creality = ";FLAVOR:Creality OS\n;TIME:9185.19\n;Filament used:8.57695m\n;Material Diameter:1.75\n;Material Density:1.24\n;Filament Weight:25.581177\n";
        $parsedCreality = $service->parseSlicerMetadataText($creality, 'k1_pieza.gcode');
        $this->assertTrue($parsedCreality['found']);
        $this->assertSame('Creality OS', $parsedCreality['slicer']);
        $this->assertSame(2, $parsedCreality['hours']);
        $this->assertSame(33, $parsedCreality['minutes']);
        $this->assertEquals(25.58, $parsedCreality['grams']);

        // Creality Slicer cuando solo trae metros (convierte metros -> gramos usando diámetro y densidad)
        $crealityMeters = "; generated by Creality_Print 4.3\n;TIME:3600\n;Filament used:8.57695m\n;Material Diameter:1.75\n;Material Density:1.24\n";
        $parsedCrealityMeters = $service->parseSlicerMetadataText($crealityMeters, 'ender3.gcode');
        $this->assertSame(1, $parsedCrealityMeters['hours']);
        $this->assertSame(0, $parsedCrealityMeters['minutes']);
        $this->assertEquals(25.58, $parsedCrealityMeters['grams']);

        // Cura gcode
        $cura = ";FLAVOR:Marlin\n;TIME:5400\n;Filament weight = 41.2g\n";
        $parsedCura = $service->parseSlicerMetadataText($cura, 'pieza.gcode');
        $this->assertSame(1, $parsedCura['hours']);
        $this->assertSame(30, $parsedCura['minutes']);
        $this->assertEquals(41.2, $parsedCura['grams']);

        // Endpoint AJAX con archivo .3mf real
        $tmpPath = tempnam(sys_get_temp_dir(), 'test3mf_') . '.3mf';
        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE);
        $zip->addFromString('Metadata/slice_info.config', '<plate><metadata key="prediction" value="7500"/><filament used_g="30.5"/><filament used_g="12.25"/></plate>');
        $zip->close();

        try {
            $upload = new UploadedFile($tmpPath, 'llavero.3mf', 'application/zip', null, true);
            $this->actingAs($admin)->post('/impresion-3d/parse-slicer', ['slicer_file' => $upload])
                ->assertOk()
                ->assertJson([
                    'ok' => true,
                    'data' => [
                        'hours' => 2,
                        'minutes' => 5,
                        'grams' => 42.75,
                    ],
                ]);
        } finally {
            @unlink($tmpPath);
        }
    }
}
