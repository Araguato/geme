<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CashShift;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\FiscalDocument;
use App\Models\FiscalLedger;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemSerial;
use App\Models\Party;
use App\Models\Payment;
use App\Models\Product;
use App\Models\RmaCase;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\StockItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\InventoryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RmaWarrantyTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;
    private Product $phone;
    private Product $cable;
    private StockItem $phoneStock;
    private StockItem $cableStock;
    private SalesLocation $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Telefonía', 'is_active' => true, 'warranty_months' => 3]);
        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Principal', 'is_active' => true]);
        $location = Location::create(['warehouse_id' => $warehouse->id, 'code' => 'G', 'name' => 'General', 'is_active' => true]);
        $this->shop = SalesLocation::create(['name' => 'Tienda', 'warehouse_id' => $warehouse->id, 'is_active' => true]);

        $this->phone = Product::create([
            'category_id' => $this->category->id, 'name' => 'Teléfono X', 'price' => 100, 'tax_rate' => 16,
            'is_active' => true, 'is_stock_tracked' => true, 'warranty_months' => 12, 'requires_serial' => true,
        ]);
        $this->cable = Product::create([
            'category_id' => $this->category->id, 'name' => 'Cable USB', 'price' => 10, 'tax_rate' => 16,
            'is_active' => true, 'is_stock_tracked' => true,
        ]);
        $this->phoneStock = StockItem::create(['product_id' => $this->phone->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id, 'quantity' => 10, 'average_cost' => 60]);
        $this->cableStock = StockItem::create(['product_id' => $this->cable->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id, 'quantity' => 10, 'average_cost' => 4]);
        InventoryService::syncStockQuantity($this->phone);
        InventoryService::syncStockQuantity($this->cable);
    }

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    private function openShift(User $user): CashShift
    {
        return CashShift::create(['user_id' => $user->id, 'sales_location_id' => $this->shop->id, 'opened_at' => now(), 'opening_amount' => 0, 'is_active' => true]);
    }

    private function sell(User $cashier, Product $product, float $qty, ?string $serials = null)
    {
        $item = ['product_id' => $product->id, 'quantity' => $qty, 'unit_price' => $product->price];
        if ($serials !== null) {
            $item['serials'] = $serials;
        }

        return $this->actingAs($cashier)->post('/pos', [
            'items' => [$item],
            'payment' => ['method' => 'cash', 'amount' => 0],
        ]);
    }

    private function supplier(): Supplier
    {
        $party = Party::create(['type' => 'supplier', 'name' => 'Distribuidora Uno', 'is_active' => true]);

        return Supplier::create(['party_id' => $party->id]);
    }

    public function test_sale_requires_one_serial_per_unit_and_snapshots_the_warranty(): void
    {
        $cashier = $this->user('cajero');
        $this->openShift($cashier);

        $this->sell($cashier, $this->phone, 2)->assertSessionHasErrors('items');
        $this->sell($cashier, $this->phone, 2, 'IMEI-1')->assertSessionHasErrors('items');
        $this->sell($cashier, $this->phone, 2, "IMEI-1\nIMEI-1")->assertSessionHasErrors('items');
        $this->assertSame(0, Order::count());
        $this->assertEquals(10, (float) $this->phoneStock->fresh()->quantity);

        $this->sell($cashier, $this->phone, 2, "imei-1\n IMEI-2 ")->assertSessionHasNoErrors();
        $item = OrderItem::firstOrFail();
        $this->assertSame(12, (int) $item->warranty_months);
        $this->assertSame(now()->addMonthsNoOverflow(12)->toDateString(), $item->warranty_until->toDateString());
        $this->assertSame(['IMEI-1', 'IMEI-2'], $item->serials->pluck('serial')->all());

        // Un serial ya vendido no se vuelve a vender
        $this->sell($cashier, $this->phone, 1, 'IMEI-2')->assertSessionHasErrors('items');

        // Sin garantía propia se usa la de la categoría
        $this->sell($cashier, $this->cable, 1)->assertSessionHasNoErrors();
        $this->assertSame(3, (int) OrderItem::where('product_id', $this->cable->id)->value('warranty_months'));

        $order = Order::first();
        $this->actingAs($cashier)->get(route('pos.ticket', $order))->assertOk()->assertSee('IMEI-1')->assertSee('Recibir en garantía');
    }

    public function test_full_replacement_flow_through_the_supplier(): void
    {
        $cashier = $this->user('cajero');
        $this->openShift($cashier);
        $this->sell($cashier, $this->phone, 1, 'IMEI-A');
        $this->assertEquals(9, (float) $this->phoneStock->fresh()->quantity);

        // Recepción buscando por serial
        $this->actingAs($cashier)->get(route('rma.create', ['q' => 'imei-a']))->assertOk()->assertSee('En garantía');
        $this->actingAs($cashier)->post(route('rma.store'), [
            'order_item_id' => OrderItem::first()->id,
            'serial' => 'IMEI-A',
            'quantity' => 1,
            'customer_phone' => '0414-0000000',
            'failure_description' => 'No enciende',
            'received_condition' => 'Con cargador',
        ])->assertSessionHasNoErrors();

        $case = RmaCase::firstOrFail();
        $this->assertSame('received', $case->status);
        $this->assertSame('in_warranty', $case->warranty_status);
        $this->assertMatchesRegularExpression('/^RMA-\d{8}-001$/', $case->number);
        $this->actingAs($cashier)->get(route('rma.receipt', $case))->assertOk()->assertSee($case->number)->assertSee('IMEI-A');

        // Un segundo caso para el mismo equipo no se permite
        $this->actingAs($cashier)->post(route('rma.store'), [
            'order_item_id' => OrderItem::first()->id, 'serial' => 'IMEI-A', 'quantity' => 1, 'failure_description' => 'Otra vez',
        ])->assertSessionHasErrors('serial');

        $supplier = $this->supplier();
        $this->actingAs($cashier)->post(route('rma.review', $case), ['diagnosis' => 'Placa dañada'])->assertSessionHas('success');
        $this->actingAs($cashier)->post(route('rma.supplier', $case), ['supplier_id' => $supplier->id, 'supplier_reference' => 'G-77'])->assertSessionHas('success');
        $this->assertSame('at_supplier', $case->fresh()->status);

        // No se resuelve mientras está en el proveedor
        $this->actingAs($cashier)->post(route('rma.resolve', $case), ['resolution' => 'repair'])->assertSessionHas('error');

        $this->actingAs($cashier)->post(route('rma.supplier-return', $case), ['supplier_result' => 'replaced'])->assertSessionHas('success');
        $this->assertSame('in_review', $case->fresh()->status);

        // Cambio desde stock con serial nuevo; la unidad del proveedor entra al inventario
        $this->actingAs($cashier)->post(route('rma.resolve', $case), [
            'resolution' => 'replace', 'replacement_serial' => 'IMEI-B', 'disposition' => 'restock',
        ])->assertSessionHas('success');

        $case->refresh();
        $this->assertSame('resolved', $case->status);
        $this->assertSame('IMEI-B', $case->replacement_serial);
        $this->assertEquals(9, (float) $this->phoneStock->fresh()->quantity); // -1 cambio +1 reingreso
        $this->assertSame(1, StockMovement::where('reference_type', 'rma_case')->where('reason', 'rma_replacement')->count());
        $this->assertSame(1, StockMovement::where('reference_type', 'rma_case')->where('reason', 'rma_restock')->count());
        $this->assertSame('replaced', OrderItemSerial::where('serial', 'IMEI-A')->value('status'));
        $this->assertSame('sold', OrderItemSerial::where('serial', 'IMEI-B')->value('status'));

        // La garantía sigue: el serial nuevo apunta a la misma venta
        $this->actingAs($cashier)->get(route('rma.create', ['q' => 'IMEI-B']))->assertOk()->assertSee('En garantía');

        $this->actingAs($cashier)->post(route('rma.deliver', $case))->assertSessionHas('success');
        $case->refresh();
        $this->assertSame('closed', $case->status);
        $this->assertNotNull($case->delivered_at);
        $this->assertSame(
            ['received', 'in_review', 'at_supplier', 'in_review', 'resolved', 'closed'],
            $case->events()->pluck('to_status')->all()
        );
        $this->assertTrue(AuditLog::where('action', 'rma_resolved')->where('entity_id', $case->id)->exists());
        $this->actingAs($cashier)->get(route('rma.show', $case))->assertOk()->assertSee('Distribuidora Uno');
        $this->actingAs($cashier)->get(route('rma.index', ['status' => 'all']))->assertOk()->assertSee($case->number);
    }

    public function test_partial_refund_issues_credit_note_ledger_entry_and_cash_refund(): void
    {
        $admin = $this->user('admin');
        $shift = $this->openShift($admin);
        $this->sell($admin, $this->cable, 2)->assertSessionHasNoErrors();
        $order = Order::firstOrFail();
        $item = $order->items->first();
        $this->assertEquals(23.20, (float) $item->total);

        $this->actingAs($admin)->post(route('rma.store'), [
            'order_item_id' => $item->id, 'quantity' => 1, 'failure_description' => 'No carga',
        ])->assertSessionHasNoErrors();
        $case = RmaCase::firstOrFail();

        // Más que la parte proporcional: rechazado
        $this->actingAs($admin)->post(route('rma.resolve', $case), ['resolution' => 'refund', 'refund_amount' => 20])->assertSessionHas('error');

        $this->actingAs($admin)->post(route('rma.resolve', $case), [
            'resolution' => 'refund', 'refund_amount' => 11.60, 'refund_method' => 'pagomovil', 'disposition' => 'scrap',
        ])->assertSessionHas('success');

        $case->refresh();
        $note = CreditNote::findOrFail($case->credit_note_id);
        $this->assertEquals(11.60, (float) $note->amount);
        $this->assertSame($order->order_number, $note->affected_document_number);

        $ledger = FiscalLedger::where('related_type', CreditNote::class)->where('related_id', $note->id)->firstOrFail();
        $this->assertSame('NOTA_CREDITO', $ledger->document_type);
        $this->assertEquals(10.00, (float) $ledger->taxable_amount);
        $this->assertEquals(1.60, (float) $ledger->tax_amount);
        $this->assertEquals(11.60, (float) $ledger->total_amount);

        $refund = Payment::where('order_id', $order->id)->where('amount', '<', 0)->firstOrFail();
        $this->assertEquals(-11.60, (float) $refund->amount);
        $this->assertSame('pagomovil', $refund->method);
        $this->assertSame($shift->id, (int) $refund->cash_shift_id);

        // Merma: el cable dañado no vuelve al inventario; la venta sigue completada
        $this->assertEquals(8, (float) $this->cableStock->fresh()->quantity);
        $this->assertSame('completed', $order->fresh()->status);

        // Segundo cable: queda reembolsable solo el resto de la línea
        $this->actingAs($admin)->post(route('rma.store'), ['order_item_id' => $item->id, 'quantity' => 1, 'failure_description' => 'Tampoco carga']);
        $second = RmaCase::latest('id')->first();
        $this->actingAs($admin)->post(route('rma.resolve', $second), ['resolution' => 'refund', 'disposition' => 'restock'])->assertSessionHas('success');
        $this->assertEquals(11.60, (float) $second->fresh()->refund_amount);
        $this->assertEquals(9, (float) $this->cableStock->fresh()->quantity);

        // Línea agotada: nada más que reembolsar
        $this->actingAs($admin)->post(route('rma.store'), ['order_item_id' => $item->id, 'quantity' => 1, 'failure_description' => 'Tercero']);
        $third = RmaCase::latest('id')->first();
        $this->actingAs($admin)->post(route('rma.resolve', $third), ['resolution' => 'refund'])->assertSessionHas('error');
        $this->assertSame('received', $third->fresh()->status);
    }

    public function test_cashier_cannot_refund_and_issued_fiscal_invoices_block_refunds(): void
    {
        $cashier = $this->user('cajero');
        $this->openShift($cashier);
        $this->sell($cashier, $this->cable, 1);
        $item = OrderItem::firstOrFail();

        $this->actingAs($cashier)->post(route('rma.store'), ['order_item_id' => $item->id, 'quantity' => 1, 'failure_description' => 'Falla']);
        $case = RmaCase::firstOrFail();
        $this->actingAs($cashier)->post(route('rma.resolve', $case), ['resolution' => 'refund'])->assertSessionHas('error');
        $this->assertSame(0, CreditNote::count());

        $admin = $this->user('admin');
        $this->openShift($admin);
        FiscalDocument::create([
            'order_id' => $item->order_id, 'document_type' => 'FACTURA', 'status' => 'issued', 'provider' => 'imprenta_x',
            'invoice_number' => '00001', 'control_number' => '00-00001',
        ]);
        $this->actingAs($admin)->post(route('rma.resolve', $case), ['resolution' => 'refund'])->assertSessionHas('error');
        $this->assertSame(0, Payment::where('amount', '<', 0)->count());

        // Reparación sí la puede registrar la caja
        $this->actingAs($cashier)->post(route('rma.resolve', $case), ['resolution' => 'repair', 'notes' => 'Se cambió el conector'])->assertSessionHas('success');
        $this->assertSame('resolved', $case->fresh()->status);
    }

    public function test_expired_warranty_rejection_cancellation_and_cases_without_sale(): void
    {
        $cashier = $this->user('vendedor');
        $this->openShift($cashier);
        $this->sell($cashier, $this->cable, 1);
        $item = OrderItem::firstOrFail();

        $this->travel(4)->months();
        $this->actingAs($cashier)->post(route('rma.store'), ['order_item_id' => $item->id, 'quantity' => 1, 'failure_description' => 'Se partió']);
        $case = RmaCase::firstOrFail();
        $this->assertSame('expired', $case->warranty_status);

        // Rechazar exige explicar el motivo
        $this->actingAs($cashier)->post(route('rma.resolve', $case), ['resolution' => 'rejected'])->assertSessionHas('error');
        $this->actingAs($cashier)->post(route('rma.resolve', $case), ['resolution' => 'rejected', 'notes' => 'Garantía vencida y daño por golpe'])->assertSessionHas('success');
        $this->actingAs($cashier)->post(route('rma.cancel', $case), ['reason' => 'Ya está resuelto'])->assertSessionHas('error');

        // Equipo sin venta registrada
        $this->actingAs($cashier)->post(route('rma.store'), [
            'product_id' => $this->phone->id, 'serial' => 'EXT-9', 'quantity' => 1, 'failure_description' => 'Comprado en otra sede',
        ])->assertSessionHasNoErrors();
        $external = RmaCase::where('serial', 'EXT-9')->firstOrFail();
        $this->assertSame('unknown', $external->warranty_status);
        $this->actingAs($cashier)->post(route('rma.cancel', $external), ['reason' => 'Cliente desistió'])->assertSessionHas('success');
        $this->assertSame('cancelled', $external->fresh()->status);

        // Sin permisos: contable y despachador no entran al módulo
        $this->actingAs($this->user('contable'))->get(route('rma.index'))->assertForbidden();
    }

    public function test_missing_serials_can_be_registered_from_the_ticket(): void
    {
        $admin = $this->user('admin');
        $this->openShift($admin);
        $this->sell($admin, $this->cable, 2);
        $item = OrderItem::firstOrFail();
        $this->cable->update(['requires_serial' => true]); // se activó después de vender

        $this->actingAs($admin)->post(route('order-items.serials', $item), ['serials' => 'C-1, C-2'])->assertSessionHas('success');
        $this->assertSame(2, $item->serials()->count());
        $this->actingAs($admin)->post(route('order-items.serials', $item), ['serials' => 'C-3'])->assertSessionHas('error');
    }

    public function test_product_and_category_forms_save_warranty_settings(): void
    {
        $admin = $this->user('admin');

        $this->actingAs($admin)->put(route('categories.update', $this->category), [
            'name' => 'Telefonía', 'warranty_months' => 6, 'is_active' => 1,
        ])->assertRedirect();
        $this->assertSame(6, (int) $this->category->fresh()->warranty_months);

        $this->actingAs($admin)->get(route('products.edit', $this->phone))->assertOk()->assertSee('Requiere serial/IMEI');
        $this->actingAs($admin)->get(route('products.create'))->assertOk()->assertSee('Garantía (meses)');
        $this->actingAs($admin)->get(route('categories.edit', $this->category))->assertOk()->assertSee('Garantía por defecto');

        $this->openShift($admin);
        $this->actingAs($admin)->get(route('pos.index'))->assertOk()->assertSee('data-requires-serial="1"', false);
        $this->actingAs($admin)->get(route('rma.create'))->assertOk();
        $this->actingAs($admin)->get(route('rma.index'))->assertOk()->assertSee('Recibir equipo');
    }
}
