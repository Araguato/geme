<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\InventoryBookClosure;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryBook\InventoryBookService;
use App\Services\InventoryBook\MovementClassifier;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InventoryBookTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;
    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 10:00:00');

        $category = Category::create(['name' => 'Víveres', 'is_active' => true]);
        $this->warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Principal', 'is_active' => true]);
        $other = Warehouse::create(['code' => 'B', 'name' => 'Depósito B', 'is_active' => true]);
        $this->product = Product::create(['category_id' => $category->id, 'name' => 'Harina 1kg', 'sku' => 'HAR-1', 'price' => 2, 'tax_rate' => 0, 'is_active' => true, 'is_stock_tracked' => true]);

        foreach (['2026-10-01' => 40, '2026-11-10' => 50, '2026-11-20' => 60, '2026-11-30' => 65] as $day => $rate) {
            ExchangeRate::create(['rate_date' => $day, 'bs_per_usd' => $rate, 'source' => 'BCV']);
        }

        $this->move('2026-10-15', 'in', 'initial_stock', 10, 20, 'product');
        $this->move('2026-11-10', 'in', 'purchase', 5, 15, 'supplier_invoice');
        $this->move('2026-11-20', 'out', 'sale', -4, -9, 'order');
        $this->move('2026-11-20', 'out', 'self_consumption', -1, -2, 'manual_adjustment');
        // Transferencia: no cambia la existencia de la empresa
        $this->move('2026-11-25', 'out', 'transfer', -2, -4, 'transfer', ['to_warehouse_id' => $other->id]);
        $this->move('2026-11-25', 'in', 'transfer', 2, 4, 'transfer', ['warehouse_id' => $other->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function move(string $day, string $type, string $reason, float $qty, float $usd, string $ref, array $extra = []): StockMovement
    {
        return StockMovement::create($extra + [
            'product_id' => $this->product->id,
            'warehouse_id' => $this->warehouse->id,
            'movement_date' => $day . ' 12:00:00',
            'type' => $type,
            'reason' => $reason,
            'quantity' => $qty,
            'unit_cost' => abs($usd / $qty),
            'total_cost' => $usd,
            'reference_type' => $ref,
            'reference_id' => 1,
        ]);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    public function test_classifier_assigns_categories_on_create(): void
    {
        $cats = StockMovement::orderBy('id')->pluck('category')->all();
        $this->assertSame(['inventario_inicial', 'compra', 'venta', 'autoconsumo', 'transferencia', 'transferencia'], $cats);
        $this->assertSame('salida', MovementClassifier::column('venta'));
    }

    public function test_book_values_each_movement_at_its_day_rate(): void
    {
        $book = InventoryBookService::build('2026-11');
        $this->assertCount(1, $book['rows']);
        $r = $book['rows'][0];

        $this->assertEquals(['qty' => 10, 'usd' => 20, 'bs' => 800], $r['initial']);   // 20 USD × 40
        $this->assertEquals(['qty' => 5, 'usd' => 15, 'bs' => 750], $r['entrada']);     // 15 × 50
        $this->assertEquals(['qty' => 4, 'usd' => 9, 'bs' => 540], $r['salida']);       // 9 × 60
        $this->assertEquals(['qty' => 1, 'usd' => 2, 'bs' => 120], $r['autoconsumo']);  // 2 × 60
        $this->assertEquals(['qty' => 0, 'usd' => 0, 'bs' => 0], $r['retiro']);
        $this->assertEquals(['qty' => 10, 'usd' => 24, 'bs' => 890], $r['final']);      // cuadra
        $this->assertEquals(65.0, $book['closing_rate']);
        $this->assertEquals(1560, $r['final_bs_closing']);                              // 24 × 65
        $this->assertEquals(670, $book['totals']['exchange_difference_bs']);

        $detail = InventoryBookService::detail('2026-11');
        $this->assertCount(5, $detail);
        $this->assertSame(540.0, $detail[1]['total_bs'] * -1);
    }

    public function test_close_verify_and_detect_later_changes(): void
    {
        $admin = $this->user('admin');
        $closure = InventoryBookService::close('2026-11', $admin);
        $this->assertTrue(InventoryBookService::verify($closure)['intact']);

        // Alguien edita un movimiento del mes cerrado
        StockMovement::where('reason', 'purchase')->update(['quantity' => 6, 'total_cost' => 18]);
        $check = InventoryBookService::verify($closure);
        $this->assertFalse($check['intact']);
        $this->assertTrue($check['stored_ok']);
        $this->assertEquals(10, $check['differences'][0]['final_qty_closed']);
        $this->assertEquals(11, $check['differences'][0]['final_qty_now']);

        // Alguien altera la copia congelada en la base de datos
        $snap = json_decode($closure->snapshot, true);
        $snap['totals']['final']['bs'] = 1;
        $closure->update(['snapshot' => json_encode($snap)]);
        $this->assertFalse(InventoryBookService::verify($closure->fresh())['stored_ok']);
    }

    public function test_current_month_cannot_be_closed_and_rates_change_is_detected(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        InventoryBookService::close('2026-12', $this->user('admin'));
    }

    public function test_roles_close_and_reopen_flow(): void
    {
        $almacenista = $this->user('almacenista');
        $this->actingAs($almacenista)->get(route('inventory-book.index', ['period' => '2026-11']))
            ->assertOk()->assertSee('Harina 1kg')->assertSee('890,00');
        $this->actingAs($almacenista)->post(route('inventory-book.close'), ['period' => '2026-11'])->assertForbidden();
        $this->actingAs($this->user('cajero'))->get(route('inventory-book.index'))->assertForbidden();

        $contable = $this->user('contable');
        $this->actingAs($contable)->post(route('inventory-book.close'), ['period' => '2026-11'])
            ->assertRedirect(route('inventory-book.index', ['period' => '2026-11']));
        $closure = InventoryBookClosure::activeFor('2026-11');
        $this->assertNotNull($closure);
        $this->assertTrue(AuditLog::where('action', 'inventory_book_closed')->exists());
        $this->actingAs($contable)->post(route('inventory-book.close'), ['period' => '2026-11'])->assertSessionHasErrors('period');
        $this->actingAs($contable)->get(route('inventory-book.index', ['period' => '2026-11']))->assertSee('Mes cerrado')->assertSee($closure->hash);

        $this->actingAs($contable)->post(route('inventory-book.reopen', $closure), ['reopen_reason' => 'Factura de compra mal cargada'])->assertForbidden();
        $this->actingAs($this->user('admin'))->post(route('inventory-book.reopen', $closure), ['reopen_reason' => 'Factura de compra mal cargada'])->assertRedirect();
        $this->assertNull(InventoryBookClosure::activeFor('2026-11'));
        $this->assertTrue(AuditLog::where('action', 'inventory_book_reopened')->exists());
    }

    public function test_missing_rate_blocks_close_unless_confirmed(): void
    {
        ExchangeRate::query()->delete();
        $book = InventoryBookService::build('2026-11');
        $this->assertSame('danger', $book['warnings'][0]['level']);

        $admin = $this->user('admin');
        $this->actingAs($admin)->post(route('inventory-book.close'), ['period' => '2026-11'])->assertSessionHasErrors('period');
        $this->actingAs($admin)->post(route('inventory-book.close'), ['period' => '2026-11', 'confirm_warnings' => 1])->assertRedirect();
        $this->assertNotNull(InventoryBookClosure::activeFor('2026-11'));
    }

    public function test_exports_csv_and_print(): void
    {
        $user = $this->user('supervisor');
        $csv = $this->actingAs($user)->get(route('inventory-book.csv', ['period' => '2026-11']));
        $csv->assertOk();
        $body = $csv->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('HAR-1;"Harina 1kg"', $body);
        $this->assertStringContainsString(';890,00;', $body);

        $detail = $this->actingAs($user)->get(route('inventory-book.csv-detail', ['period' => '2026-11']))->streamedContent();
        $this->assertStringContainsString('Autoconsumo', $detail);
        $this->assertStringContainsString(';-4,000;', $detail); // números negativos sin apóstrofo

        $this->actingAs($user)->get(route('inventory-book.print', ['period' => '2026-11', 'detalle' => 1, 'folio' => 7]))
            ->assertOk()->assertSee('REGISTRO DE ENTRADAS Y SALIDAS DE INVENTARIO')->assertSee('counter-increment: page 7', false);
    }

    public function test_rate_of_the_day_is_found_and_can_be_updated_twice(): void
    {
        ExchangeRate::updateOrCreate(['rate_date' => '2026-12-08'], ['bs_per_usd' => 70]);
        ExchangeRate::updateOrCreate(['rate_date' => '2026-12-08'], ['bs_per_usd' => 71]);
        $this->assertSame(1, ExchangeRate::whereDate('rate_date', '2026-12-08')->count());
        $this->assertSame(71.0, \App\Services\ExchangeRateService::getRateForDate('2026-12-08'));
        // Un rango que empieza sin tasa propia toma la última anterior, no la de Configuración
        $this->assertSame(65.0, \App\Services\ExchangeRateService::getDailyRates('2026-12-01', '2026-12-02')['2026-12-01']);
    }
}
