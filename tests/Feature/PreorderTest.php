<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\FiscalLedger;
use App\Models\Location;
use App\Models\Order;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreorderTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private Product $product;
    private StockItem $stock;
    private SalesLocation $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'General', 'is_active' => true]);
        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Principal', 'is_active' => true]);
        $location = Location::create(['warehouse_id' => $warehouse->id, 'code' => 'G', 'name' => 'General', 'is_active' => true]);
        $this->shop = SalesLocation::create(['name' => 'Tienda', 'warehouse_id' => $warehouse->id, 'is_active' => true]);
        $this->product = Product::create([
            'category_id' => $this->category->id, 'name' => 'Torta', 'price' => 20, 'tax_rate' => 16,
            'is_active' => true, 'is_stock_tracked' => true,
        ]);
        $this->stock = StockItem::create([
            'product_id' => $this->product->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id,
            'quantity' => 5, 'average_cost' => 8,
        ]);
        InventoryService::syncStockQuantity($this->product);
        Setting::set('bcv_rate', 900);
    }

    private function user(string $role, bool $shift = true): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);
        if ($shift) {
            CashShift::create(['user_id' => $user->id, 'sales_location_id' => $this->shop->id, 'opened_at' => now(), 'opening_amount' => 0, 'is_active' => true]);
        }

        return $user;
    }

    private function guestData(array $extra = []): array
    {
        return $extra + [
            'customer_name' => 'Ana Pérez', 'customer_document' => 'v-12.345.678', 'customer_phone' => '0414 1234567',
            'delivery_method' => 'pickup', 'privacy' => '1',
        ];
    }

    private function webOrder(float $qty = 1): Order
    {
        $this->post('/pedido/carrito', ['product_id' => $this->product->id, 'quantity' => $qty])->assertSessionHas('success');
        $this->post('/pedido', $this->guestData())->assertSessionHasNoErrors()->assertRedirect(route('public.order.success'));

        return Order::latest('id')->firstOrFail();
    }

    private function mobilePayment(array $extra = []): array
    {
        return $extra + [
            'method' => 'pagomovil', 'currency' => 'bs', 'amount' => 9000, 'reference' => '001234567890',
            'payer_bank' => '0102', 'payer_document' => 'V12345678', 'payer_phone' => '04141234567', 'verified' => '1',
        ];
    }

    public function test_guest_can_order_without_account(): void
    {
        $order = $this->webOrder(2);

        $this->assertGuest();
        $this->assertSame('online', $order->type);
        $this->assertSame('pending', $order->status);
        $this->assertSame('V12345678', $order->customer_document);
        $this->assertEquals(40, (float) $order->subtotal);
        $this->assertEquals(6.4, (float) $order->tax);
        $this->assertEquals(46.4, (float) $order->total);
        // Nada se descuenta, no hay asiento y no se crea ficha de cliente hasta confirmar
        $this->assertEquals(5, (float) $this->stock->fresh()->quantity);
        $this->assertSame(0, FiscalLedger::count());
        $this->assertSame(0, Party::count());

        $this->get('/pedido/confirmado')->assertOk()->assertSee($order->order_number);
    }

    public function test_public_pages_work_without_login_and_hide_raw_materials(): void
    {
        Setting::set('business_whatsapp', '584141112233');
        $raw = Product::create(['category_id' => $this->category->id, 'name' => 'Harina interna', 'price' => 1, 'is_active' => true, 'is_raw_material' => true]);

        $this->get('/pedido')->assertOk()->assertSee('Torta')->assertDontSee('Harina interna');
        $this->get('/catalogo')->assertOk()->assertSee('Hacer pedido')->assertDontSee('Harina interna');
        $this->get("/catalogo/{$this->product->id}")->assertOk()->assertSee('Agregar al pedido')->assertSee('wa.me/584141112233');
        $this->get("/catalogo/{$raw->id}")->assertNotFound();
        $this->post('/pedido/carrito', ['product_id' => $raw->id, 'quantity' => 1])->assertSessionHas('error');

        $this->post('/pedido/carrito', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->get('/pedido/carrito')->assertOk()->assertSee('Torta');
        $this->get('/pedido/checkout')->assertOk()->assertSee('Cédula o RIF');
    }

    public function test_order_uses_current_price_and_validates_data_and_stock(): void
    {
        $this->post('/pedido/carrito', ['product_id' => $this->product->id, 'quantity' => 2]);
        $this->product->update(['price' => 25]);

        $this->post('/pedido', $this->guestData(['customer_document' => 'abc', 'customer_phone' => '123']))
            ->assertSessionHasErrors('customer_document');
        $this->post('/pedido', $this->guestData(['privacy' => null]))->assertSessionHasErrors('privacy');

        $this->stock->update(['quantity' => 1]);
        $this->post('/pedido', $this->guestData())->assertSessionHasErrors('items');
        $this->assertSame(0, Order::count());

        $this->stock->update(['quantity' => 5]);
        $this->post('/pedido', $this->guestData())->assertSessionHasNoErrors();
        $this->assertEquals(25, (float) Order::first()->items()->first()->unit_price);
    }

    public function test_honeypot_and_rate_limit(): void
    {
        $this->post('/pedido/carrito', ['product_id' => $this->product->id, 'quantity' => 1]);
        $this->post('/pedido', $this->guestData(['website' => 'spam']))->assertRedirect(route('catalog.index'));
        $this->assertSame(0, Order::count());

        for ($i = 0; $i < 4; $i++) {
            $this->post('/pedido', $this->guestData(['privacy' => null]));
        }
        $this->post('/pedido', $this->guestData())->assertStatus(429);
    }

    public function test_confirming_phone_links_customer_without_overwriting_existing_data(): void
    {
        $existing = Party::create(['type' => 'customer', 'name' => 'Nombre Real', 'document_type' => 'CI', 'document_number' => 'V-12345678', 'is_active' => true]);
        $order = $this->webOrder();
        $this->assertNull($order->customer_party_id);

        $this->actingAs($this->user('vendedor'))->post("/pedidos/{$order->id}/telefono")->assertSessionHasNoErrors();

        $this->assertSame($existing->id, $order->fresh()->customer_party_id);
        $this->assertSame('Nombre Real', $existing->fresh()->name);
        $this->assertNotNull($order->fresh()->phone_confirmed_at);
        $this->assertSame(1, Party::count());
    }

    public function test_deposit_requires_bank_check_and_rejects_reused_reference(): void
    {
        $seller = $this->user('vendedor');
        $first = $this->webOrder();
        $second = $this->webOrder();

        $this->actingAs($seller)->post("/pedidos/{$first->id}/abonos", $this->mobilePayment(['verified' => null]))
            ->assertSessionHasErrors('verified');
        $this->actingAs($seller)->post("/pedidos/{$first->id}/abonos", $this->mobilePayment())->assertSessionHasNoErrors();

        $payment = Payment::firstOrFail();
        $this->assertEquals(10, (float) $payment->amount);
        $this->assertEquals(9000, (float) $payment->amount_bs);
        $this->assertSame('partial', $first->fresh()->payment_status);
        $this->assertSame('Anticipo verificado', $first->fresh()->verificationState(10)[0]);

        // Misma referencia, completa o recortada, en otro pedido
        $this->actingAs($seller)->post("/pedidos/{$second->id}/abonos", $this->mobilePayment())->assertSessionHasErrors('reference');
        $this->actingAs($seller)->post("/pedidos/{$second->id}/abonos", $this->mobilePayment(['reference' => '567890']))
            ->assertSessionHasErrors('reference');
        // Otro banco puede coincidir en número
        $this->actingAs($seller)->post("/pedidos/{$second->id}/abonos", $this->mobilePayment(['payer_bank' => '0134']))
            ->assertSessionHasNoErrors();
        $this->assertSame(2, Payment::count());
    }

    public function test_deposit_needs_open_shift_and_cannot_exceed_balance(): void
    {
        $order = $this->webOrder();

        $this->actingAs($this->user('vendedor', false))->post("/pedidos/{$order->id}/abonos", $this->mobilePayment())
            ->assertSessionHasErrors('order');
        $this->actingAs($this->user('cajero'))->post("/pedidos/{$order->id}/abonos", ['method' => 'cash', 'currency' => 'usd', 'amount' => 100])
            ->assertSessionHasErrors('amount');
        $this->assertSame(0, Payment::count());
    }

    public function test_delivery_collects_balance_moves_stock_and_counts_as_todays_sale(): void
    {
        $this->travelTo(now()->subDays(5));
        $order = $this->webOrder(2);
        $this->travelBack();
        $cashier = $this->user('cajero');

        $this->actingAs($cashier)->post("/pedidos/{$order->id}/abonos", $this->mobilePayment())->assertSessionHasNoErrors();
        $this->actingAs($cashier)->post("/pedidos/{$order->id}/entregar", ['document_kind' => 'factura', 'method' => 'cash', 'currency' => 'usd'])
            ->assertSessionHasNoErrors()->assertRedirect(route('pos.ticket', $order));

        $order->refresh();
        $this->assertSame('completed', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertEquals(46.4, (float) Payment::where('order_id', $order->id)->sum('amount'));
        $this->assertEquals(3, (float) $this->stock->fresh()->quantity);
        $this->assertTrue($order->created_at->isToday());
        $this->assertTrue($order->ordered_at->lt(now()->subDays(4)));
        $this->assertSame(1, FiscalLedger::count());
        $this->assertEquals(46.4, (float) FiscalLedger::first()->total_amount);
        $this->assertSame('V12345678', FiscalLedger::first()->partner_tax_id);
        $this->get(route('pos.ticket', $order))->assertOk();

        // No se puede entregar ni abonar dos veces
        $this->actingAs($cashier)->post("/pedidos/{$order->id}/entregar", ['document_kind' => 'factura'])->assertSessionHasErrors('order');
        $this->assertEquals(3, (float) $this->stock->fresh()->quantity);

        // La venta se puede anular como cualquier otra
        $this->actingAs($this->user('admin'))->post("/pos/ticket/{$order->id}/anular", ['reason' => 'Error de prueba']);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertEquals(5, (float) $this->stock->fresh()->quantity);
        $this->assertEquals(0, (float) Payment::where('order_id', $order->id)->sum('amount'));
    }

    public function test_failed_delivery_leaves_nothing_half_done(): void
    {
        $order = $this->webOrder(2);
        $this->stock->update(['quantity' => 1]);

        $this->actingAs($this->user('cajero'))
            ->post("/pedidos/{$order->id}/entregar", ['document_kind' => 'factura', 'method' => 'cash', 'currency' => 'usd'])
            ->assertSessionHasErrors('items');

        $this->assertSame('pending', $order->fresh()->status);
        $this->assertSame(0, Payment::count());
        $this->assertSame(0, FiscalLedger::count());
    }

    public function test_cancel_with_deposit_is_for_management_and_refunds(): void
    {
        $order = $this->webOrder();
        $seller = $this->user('vendedor');
        $this->actingAs($seller)->post("/pedidos/{$order->id}/abonos", $this->mobilePayment());

        $this->actingAs($seller)->post("/pedidos/{$order->id}/cancelar", ['reason' => 'Cliente desistió'])->assertSessionHasErrors('order');
        $this->actingAs($this->user('supervisor'))->post("/pedidos/{$order->id}/cancelar", ['reason' => 'Cliente desistió'])
            ->assertSessionHasNoErrors();

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('refunded', $order->fresh()->payment_status);
        $this->assertEquals(0, (float) Payment::where('order_id', $order->id)->sum('amount'));
    }

    public function test_staff_creates_edits_and_sees_preorders(): void
    {
        $seller = $this->user('vendedor');

        $this->actingAs($seller)->get('/pedidos/nuevo')->assertOk();
        $this->actingAs($seller)->post('/pedidos', [
            'customer_name' => 'Luis', 'customer_phone' => '04240000000', 'due_date' => now()->addDays(3)->toDateString(),
            'items' => [['product_id' => $this->product->id, 'quantity' => 1, 'unit_price' => 1]],
        ])->assertSessionHasNoErrors();

        $order = Order::firstOrFail();
        $this->assertSame('delivery', $order->type);
        // Un vendedor no puede cambiar el precio
        $this->assertEquals(20, (float) $order->items()->first()->unit_price);

        $item = $order->items()->first();
        $this->actingAs($this->user('admin'))->put("/pedidos/{$order->id}", [
            'items' => [$item->id => ['quantity' => 2, 'unit_price' => 18]],
        ])->assertSessionHasNoErrors();
        $this->assertEquals(41.76, (float) $order->fresh()->total);

        $this->actingAs($seller)->get('/pedidos')->assertOk()->assertSee($order->order_number)->assertSee('Sin verificar');
        $this->actingAs($seller)->get("/pedidos/{$order->id}")->assertOk()->assertSee('Registrar abono')->assertSee('Pedidos y encargos');
        $this->actingAs($seller)->get('/pedidos?estado=cancelled')->assertOk();
    }

    public function test_only_sales_staff_reach_preorders(): void
    {
        $order = $this->webOrder();

        $this->get('/pedidos')->assertRedirect('/login');
        $this->actingAs($this->user('cliente', false))->get("/pedidos/{$order->id}")->assertForbidden();
        $this->actingAs($this->user('almacenista', false))->get('/pedidos')->assertForbidden();
        $this->actingAs($this->user('vendedor'))->post('/pedidos-ajustes', ['business_whatsapp' => '04141112233'])->assertForbidden();
        $this->actingAs($this->user('admin'))->post('/pedidos-ajustes', ['business_whatsapp' => '0414 111 2233'])->assertSessionHasNoErrors();
        $this->assertSame('584141112233', Setting::get('business_whatsapp'));
    }
}
