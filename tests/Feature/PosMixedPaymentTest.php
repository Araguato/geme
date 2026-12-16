<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\CashShift;
use App\Models\Location;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\ExchangeRateService;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PosMixedPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $category = Category::create(['name' => 'General', 'is_active' => true]);
        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Principal', 'is_active' => true]);
        $location = Location::create(['warehouse_id' => $warehouse->id, 'code' => 'G', 'name' => 'General', 'is_active' => true]);
        $shop = SalesLocation::create(['name' => 'Tienda', 'warehouse_id' => $warehouse->id, 'is_active' => true]);

        $this->product = Product::create(['category_id' => $category->id, 'name' => 'Harina', 'price' => 10, 'is_active' => true]);
        StockItem::create(['product_id' => $this->product->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id, 'quantity' => 10, 'average_cost' => 2]);
        InventoryService::syncStockQuantity($this->product);

        $this->cashier = User::factory()->create();
        $this->cashier->roles()->attach(Role::firstOrCreate(['name' => 'cajero'])->id);
        CashShift::create(['user_id' => $this->cashier->id, 'sales_location_id' => $shop->id, 'opened_at' => now(), 'opening_amount' => 0, 'is_active' => true]);
    }

    public function test_mixed_payment_splits_cash_and_pagomovil(): void
    {
        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payments' => [
                ['method' => 'cash', 'amount' => 12],
                ['method' => 'pagomovil', 'amount' => 8, 'reference' => 'PM-1'],
            ],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $order = Order::latest('id')->first();
        $payments = Payment::where('order_id', $order->id)->get();
        $this->assertSame(2, $payments->count());
        $this->assertEquals(12.0, (float) $payments->firstWhere('method', 'cash')->amount);
        $this->assertEquals(8.0, (float) $payments->firstWhere('method', 'pagomovil')->amount);
        $this->assertEquals(20.0, (float) $payments->sum('amount'));
    }

    public function test_cash_bs_payment_stores_bs_amount_and_usd_equivalent(): void
    {
        Setting::set('bcv_rate', 40);
        $rate = (float) ExchangeRateService::getRateForDate(now());
        $this->assertGreaterThan(0, $rate, 'La prueba necesita una tasa BCV del día');

        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 10]],
            'payments' => [
                ['method' => 'cash_bs', 'amount_bs' => 400],
            ],
        ])->assertSessionHasNoErrors();

        $payment = Payment::latest('id')->first();
        $this->assertSame('cash_bs', $payment->method);
        $this->assertEquals(400.0, (float) $payment->amount_bs);
        $this->assertEquals(round(400 / $rate, 2), (float) $payment->amount);
    }

    public function test_mixed_payment_that_does_not_add_up_is_rejected(): void
    {
        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payments' => [
                ['method' => 'cash', 'amount' => 10],
                ['method' => 'punto', 'amount' => 5],
            ],
        ])->assertSessionHasErrors('payments');

        $this->assertSame(0, Order::count());
        $this->assertSame(0, Payment::count());
    }

    public function test_cashea_cannot_be_mixed_with_other_methods(): void
    {
        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 10]],
            'payments' => [
                ['method' => 'cashea', 'amount' => 2.5, 'cashea_initial_percentage' => 25],
                ['method' => 'cash', 'amount' => 7.5],
            ],
        ])->assertSessionHasErrors('payments');

        $this->assertSame(0, Order::count());
    }

    public function test_legacy_single_payment_still_charges_the_total(): void
    {
        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payment' => ['method' => 'cash', 'amount' => 999],
        ])->assertSessionHasNoErrors();

        $payment = Payment::latest('id')->first();
        $this->assertEquals(20.0, (float) $payment->amount, 'El pago singular cobra el total, no el monto enviado');
    }

    public function test_cash_shift_close_records_expected_and_difference(): void
    {
        $this->actingAs($this->cashier)->post('/pos', [
            'items' => [['product_id' => $this->product->id, 'quantity' => 2, 'unit_price' => 10]],
            'payments' => [
                ['method' => 'cash', 'amount' => 12],
                ['method' => 'pagomovil', 'amount' => 8],
            ],
        ])->assertSessionHasNoErrors();

        // Contó 13 en efectivo: sobran 1
        $this->actingAs($this->cashier)->post('/cash-shifts/close', [
            'counted_cash' => 13,
            'counted_pagomovil' => 8,
        ])->assertSessionHas('success');

        $shift = CashShift::latest('id')->first();
        $this->assertEquals(13.0, (float) $shift->counted_cash);
        $this->assertEquals(1.0, (float) $shift->difference);
        $this->assertFalse((bool) $shift->is_active);
    }
}
