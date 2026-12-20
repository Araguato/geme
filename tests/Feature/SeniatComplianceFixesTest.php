<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\CreditNote;
use App\Models\FiscalDocument;
use App\Models\FiscalLedger;
use App\Models\Location;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Party;
use App\Models\Product;
use App\Models\Role;
use App\Models\SalesLocation;
use App\Models\Setting;
use App\Models\StockItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Fiscal\FiscalEmissionService;
use App\Services\Fiscal\RifValidator;
use App\Services\FiscalIntegrityService;
use App\Services\FiscalLedgerService;
use App\Services\InventoryService;
use App\Services\SeniatXmlService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeniatComplianceFixesTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $user;
    }

    private function setupPos(float $bcvRate = 50.0): array
    {
        Setting::set('bcv_rate', (string) $bcvRate);
        Setting::set('company_name', 'Distribuidora Quorix C.A.');
        Setting::set('company_tax_id', 'J-12345678-4');
        Setting::set('company_address', 'Av. Principal, Caracas');
        Setting::set('fiscal_regime', 'ORDINARIO');

        $category = Category::create(['name' => 'General', 'is_active' => true]);
        $warehouse = Warehouse::create(['code' => 'MAIN', 'name' => 'Principal', 'is_active' => true]);
        $location = Location::create(['warehouse_id' => $warehouse->id, 'code' => 'G', 'name' => 'General', 'is_active' => true]);
        $shop = SalesLocation::create(['name' => 'Sucursal Centro', 'address' => 'Local 1', 'phone' => '0212-5550000', 'warehouse_id' => $warehouse->id, 'is_active' => true]);

        $taxed = Product::create(['category_id' => $category->id, 'name' => 'Mouse', 'price' => 100, 'tax_rate' => 16, 'is_active' => true]);
        $exempt = Product::create(['category_id' => $category->id, 'name' => 'Harina', 'price' => 20, 'tax_rate' => 0, 'is_active' => true]);

        foreach ([$taxed, $exempt] as $p) {
            StockItem::create(['product_id' => $p->id, 'warehouse_id' => $warehouse->id, 'location_id' => $location->id, 'quantity' => 50, 'average_cost' => 5]);
            InventoryService::syncStockQuantity($p);
        }

        $admin = $this->user('admin');
        CashShift::create(['user_id' => $admin->id, 'sales_location_id' => $shop->id, 'opened_at' => now(), 'opening_amount' => 0, 'is_active' => true]);

        return [$admin, $taxed, $exempt];
    }

    public function test_credit_notes_subtract_and_xml_and_tax_report_use_bolivares(): void
    {
        [$admin, $taxed] = $this->setupPos(50.0);

        // Venta de $100 + $16 IVA = $116 a tasa 50 Bs/$ => Base 5.000 Bs, IVA 800 Bs, Total 5.800 Bs
        $this->actingAs($admin)->post('/pos', [
            'items' => [['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100]],
            'payment' => ['method' => 'cash', 'amount' => 116],
        ])->assertSessionHasNoErrors();
        $order1 = Order::latest('id')->firstOrFail();

        // Segunda venta igual que luego se anula con Nota de Crédito
        $this->actingAs($admin)->post('/pos', [
            'items' => [['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100]],
            'payment' => ['method' => 'cash', 'amount' => 116],
        ])->assertSessionHasNoErrors();
        $order2 = Order::latest('id')->firstOrFail();

        $this->actingAs($admin)->post(route('orders.void', $order2), ['reason' => 'Devolución total'])
            ->assertSessionHas('success');

        // Compra registrada directamente en Bolívares (VES): Base 2.000 Bs, IVA 320 Bs, Total 2.320 Bs
        FiscalLedger::create([
            'entry_type' => 'entrada',
            'period' => now()->format('Y-m'),
            'company_tax_id' => 'J-12345678-4',
            'company_name' => 'Distribuidora Quorix C.A.',
            'document_date' => now()->toDateString(),
            'document_type' => 'FACTURA',
            'document_number' => 'F-PROV-01',
            'control_number' => '00-11111',
            'partner_name' => 'Proveedor Local',
            'partner_tax_id' => 'J-07013380-5',
            'currency' => 'VES',
            'exchange_rate' => 50.0,
            'taxable_amount' => 2000.00,
            'exempt_amount' => 0,
            'exonerated_amount' => 0,
            'non_subject_amount' => 0,
            'tax_amount' => 320.00,
            'tax_rate' => 16.00,
            'total_amount' => 2320.00,
            'withholding_amount' => 0,
        ]);
        FiscalIntegrityService::recalculateLedgerChainFrom();

        // XML de Ventas: 2 ventas (5.800 x 2) - 1 nota de crédito (5.800) = 5.800,00 Bs neto
        $xmlString = SeniatXmlService::generate('salida', now()->format('Y-m'));
        $xml = simplexml_load_string($xmlString);

        $this->assertSame('VES', (string) $xml->Moneda);
        $this->assertSame('3', (string) $xml->NumeroOperaciones);
        $this->assertSame('5800.00', (string) $xml->TotalMonto);
        $this->assertSame('5000.00', (string) $xml->TotalBaseImponible);
        $this->assertSame('800.00', (string) $xml->TotalIva);

        // La operación de NOTA_CREDITO lleva signo negativo en el XML
        $creditOp = null;
        foreach ($xml->Detalle->Operacion as $op) {
            if ((string) $op->TipoDocumento === 'NOTA_CREDITO') {
                $creditOp = $op;
            }
        }
        $this->assertNotNull($creditOp);
        $this->assertSame('-5800.00', (string) $creditOp->MontoTotal);
        $this->assertSame('-800.00', (string) $creditOp->MontoIva);

        // Resumen de impuestos: Ventas IVA 800 Bs - Compras IVA 320 Bs = 480,00 Bs a pagar
        $this->actingAs($admin)
            ->get(route('fiscal-ledger.tax-report', ['year' => now()->year]))
            ->assertOk()
            ->assertSee('5.800,00')
            ->assertSee('2.320,00')
            ->assertSee('Bs 480,00');

        // Libro Electrónico muestra totales netos en Bs y cadena SHA-256 íntegra
        $this->actingAs($admin)
            ->get(route('fiscal-ledger.index', ['entry_type' => 'salida', 'period' => now()->format('Y-m')]))
            ->assertOk()
            ->assertSee('5.800,00')
            ->assertSee('Cadena SHA-256 íntegra');
    }

    public function test_record_sale_preserves_order_exchange_rate_and_never_puts_customer_name_in_tax_id(): void
    {
        Setting::set('bcv_rate', '40.0');

        $order = Order::create([
            'order_number' => 'V-HIST-001',
            'type' => 'pos',
            'status' => 'completed',
            'payment_status' => 'paid',
            'customer_name' => 'Juan Pérez',
            'customer_document' => null,
            'subtotal' => 10,
            'tax' => 1.6,
            'total' => 11.6,
            'exchange_rate' => 40.0,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'name' => 'Artículo',
            'quantity' => 1,
            'unit_price' => 10,
            'tax_rate' => 16,
            'tax_amount' => 1.6,
            'total' => 11.6,
        ]);

        // La tasa BCV sube al día siguiente antes de sincronizar/reintentar el libro
        Setting::set('bcv_rate', '99.99');

        $entry = FiscalLedgerService::recordSale($order);

        $this->assertEquals(40.0, (float) $entry->exchange_rate);
        $this->assertSame('V000000000', $entry->partner_tax_id);
        $this->assertSame('Juan Pérez', $entry->partner_name);

        // Si el pedido tiene customer_document, sí lo usa como partner_tax_id
        $order->update(['customer_document' => 'V-19876543']);
        $entry2 = FiscalLedgerService::recordSale($order->refresh());
        $this->assertSame('V-19876543', $entry2->partner_tax_id);
    }

    public function test_pos_ticket_displays_seniat_issuer_buyer_exempt_mark_and_tax_breakdown(): void
    {
        [$admin, $taxed, $exempt] = $this->setupPos(45.5);

        $party = Party::create([
            'type' => 'customer',
            'name' => 'Comercial Andina C.A.',
            'document_type' => 'RIF',
            'document_number' => 'J-07013380-5',
            'is_active' => true,
        ]);

        $this->actingAs($admin)->post('/pos', [
            'customer_party_id' => $party->id,
            'items' => [
                ['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100],
                ['product_id' => $exempt->id, 'quantity' => 1, 'unit_price' => 20],
            ],
            'payment' => ['method' => 'cash', 'amount' => 136],
        ])->assertSessionHasNoErrors();

        $order = Order::latest('id')->firstOrFail();

        $this->actingAs($admin)->get(route('pos.ticket', $order))
            ->assertOk()
            ->assertSee('Distribuidora Quorix C.A.')
            ->assertSee('RIF: J-12345678-4')
            ->assertSee('Av. Principal, Caracas')
            ->assertSee('Comercial Andina C.A.')
            ->assertSee('J-07013380-5')
            ->assertSee('(E)')
            ->assertSee('Exento (E)')
            ->assertSee('Base imponible (16.00%)')
            ->assertSee('IVA (16.00%)')
            ->assertSee('Equivalente en Bs (tasa BCV 45,5000)');
    }

    public function test_orders_and_credit_notes_are_hash_chained_and_tampering_is_detected(): void
    {
        [$admin, $taxed] = $this->setupPos(50.0);

        $this->actingAs($admin)->post('/pos', [
            'items' => [['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100]],
            'payment' => ['method' => 'cash', 'amount' => 116],
        ])->assertSessionHasNoErrors();
        $o1 = Order::latest('id')->firstOrFail();

        $this->actingAs($admin)->post('/pos', [
            'items' => [['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100]],
            'payment' => ['method' => 'cash', 'amount' => 116],
        ])->assertSessionHasNoErrors();
        $o2 = Order::latest('id')->firstOrFail();

        $this->assertNotNull($o1->hash_actual);
        $this->assertNull($o1->hash_anterior);
        $this->assertSame($o1->hash_actual, $o2->hash_anterior);
        $this->assertNotNull($o2->hash_actual);

        $this->assertTrue(FiscalIntegrityService::verifyOrdersChain()['valid']);

        // Anular la segunda venta firma también la Nota de Crédito
        $this->actingAs($admin)->post(route('orders.void', $o2), ['reason' => 'Anulación auditada'])
            ->assertSessionHas('success');

        $cn = CreditNote::where('order_id', $o2->id)->firstOrFail();
        $this->assertNotNull($cn->hash_actual);
        $this->assertTrue(FiscalIntegrityService::verifyCreditNotesChain()['valid']);
        $this->assertTrue(FiscalIntegrityService::verifyLedgerChain()['valid']);

        // Alterar directamente en BD rompe la verificación
        Order::whereKey($o1->id)->update(['total' => 999.99]);
        $check = FiscalIntegrityService::verifyOrdersChain();
        $this->assertFalse($check['valid']);
        $this->assertSame($o1->id, $check['broken_id']);
    }

    public function test_contingency_report_and_scheduled_fiscal_command(): void
    {
        [$admin, $taxed] = $this->setupPos(60.0);
        Setting::set('fiscal_provider', 'sandbox');

        $this->actingAs($admin)->post('/pos', [
            'items' => [['product_id' => $taxed->id, 'quantity' => 1, 'unit_price' => 100]],
            'payment' => ['method' => 'cash', 'amount' => 116],
        ])->assertSessionHasNoErrors();

        $order = Order::latest('id')->firstOrFail();
        $doc = FiscalDocument::where('order_id', $order->id)->firstOrFail();
        // Dejar pendiente para registrar contingencia
        $doc->update(['status' => 'error', 'invoice_number' => null, 'control_number' => null]);

        FiscalEmissionService::registerContingency($doc, 'TAL-0001', '00-55555', $admin->id);

        $this->actingAs($admin)
            ->get(route('fiscal-documents.contingency-report'))
            ->assertOk()
            ->assertSee('Relación de Facturas Emitidas en Contingencia')
            ->assertSee('TAL-0001')
            ->assertSee('00-55555')
            ->assertSee('6.960,00');

        // Cajero no tiene acceso al reporte de contingencia
        $this->actingAs($this->user('cajero'))
            ->get(route('fiscal-documents.contingency-report'))
            ->assertForbidden();

        // El comando fiscal:process-pending está programado en el scheduler
        $this->artisan('schedule:list')
            ->expectsOutputToContain('fiscal:process-pending')
            ->assertExitCode(0);
    }

    public function test_rif_validator_modulo_11_check_digit(): void
    {
        $this->assertSame(0, RifValidator::expectedCheckDigit('G', '20000303'));
        $this->assertSame(6, RifValidator::expectedCheckDigit('G', '20009997'));
        $this->assertSame(5, RifValidator::expectedCheckDigit('J', '07013380'));
        $this->assertSame(4, RifValidator::expectedCheckDigit('J', '12345678'));

        $this->assertTrue(RifValidator::isValid('G-20000303-0'));
        $this->assertTrue(RifValidator::isValid('G-20009997-6'));
        $this->assertFalse(RifValidator::isValid('G-20000303-1'));
        $this->assertFalse(RifValidator::isValid('J-07013380-9'));
    }
}
