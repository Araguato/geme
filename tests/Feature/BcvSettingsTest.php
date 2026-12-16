<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Party;
use App\Models\RecurringSupplierInvoice;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Supplier;
use App\Models\SupplierInvoice;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Services\BcvSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BcvSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function createUserWithRole(string $roleName): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName])->id);

        return $user;
    }

    private function createSupplier(string $name = 'Proveedor Demo'): Supplier
    {
        $party = Party::create(['name' => $name, 'is_active' => true]);

        return Supplier::create(['party_id' => $party->id]);
    }

    public function test_can_save_rate_for_specific_past_date_without_overwriting_today_rate(): void
    {
        $admin = $this->createUserWithRole('admin');
        $today = now()->toDateString();
        $pastDate = now()->subDays(5)->toDateString();

        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $today,
                'bcv_rate' => '924.353400',
            ])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        $this->assertSame(924.3534, (float) Setting::get('bcv_rate'));

        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $pastDate,
                'bcv_rate' => '910.125000',
            ])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        $pastRow = ExchangeRate::whereDate('rate_date', $pastDate)->first();
        $this->assertNotNull($pastRow);
        $this->assertSame(910.125, (float) $pastRow->bs_per_usd);
        $this->assertSame(924.3534, (float) Setting::get('bcv_rate'));

        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $pastDate,
                'bcv_rate' => '912.500000',
            ])
            ->assertRedirect(route('settings.bcv.edit'));

        $this->assertSame(1, ExchangeRate::whereDate('rate_date', $pastDate)->count());
        $this->assertSame(912.5, (float) ExchangeRate::whereDate('rate_date', $pastDate)->value('bs_per_usd'));
        $this->assertSame(924.3534, (float) Setting::get('bcv_rate'));
    }

    public function test_future_date_does_not_overwrite_today_active_rate(): void
    {
        $contable = $this->createUserWithRole('contable');
        $today = now()->toDateString();
        $tomorrow = now()->addDay()->toDateString();

        $this->actingAs($contable)
            ->post('/settings/bcv', [
                'rate_date' => $today,
                'bcv_rate' => '920.000000',
            ])
            ->assertRedirect();

        $this->actingAs($contable)
            ->post('/settings/bcv', [
                'rate_date' => $tomorrow,
                'bcv_rate' => '935.500000',
            ])
            ->assertRedirect();

        $this->assertSame(935.5, (float) ExchangeRate::whereDate('rate_date', $tomorrow)->value('bs_per_usd'));
        $this->assertSame(920.0, (float) Setting::get('bcv_rate'));
    }

    public function test_bcv_page_renders_date_input_and_clean_dates_without_midnight_timestamp(): void
    {
        $admin = $this->createUserWithRole('admin');
        $pastDate = '2026-12-10';

        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $pastDate,
                'bcv_rate' => '915.250000',
            ])
            ->assertRedirect();

        $this->actingAs($admin)
            ->get('/settings/bcv')
            ->assertOk()
            ->assertSee('name="rate_date"', false)
            ->assertSee('step="0.000001"', false)
            ->assertSee($pastDate)
            ->assertDontSee($pastDate . ' 00:00:00')
            ->assertSee('915,250000');
    }

    public function test_bcv_sync_uses_dolarapi(): void
    {
        $admin = $this->createUserWithRole('admin');
        $today = now()->toDateString();

        Http::fake([
            BcvSyncService::DOLARAPI_CURRENT_URL => Http::response([
                'promedio' => 939.7554,
                'fechaActualizacion' => $today . 'T00:00:00-04:00',
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('settings.bcv.sync'), ['mode' => 'current'])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        $this->assertSame(939.7554, (float) ExchangeRate::whereDate('rate_date', $today)->value('bs_per_usd'));
        $this->assertSame(939.7554, (float) Setting::get('bcv_rate'));
    }

    public function test_bcv_sync_falls_back_to_dolarvzla_and_preserves_manual_edits(): void
    {
        $admin = $this->createUserWithRole('admin');
        $today = now()->toDateString();
        $yesterday = now()->subDay()->toDateString();

        // El admin corrige manualmente el día de hoy: la sincronización automática NO debe sobrescribirlo
        $this->actingAs($admin)->post('/settings/bcv', [
            'rate_date' => $today,
            'bcv_rate' => '940.100000',
        ])->assertRedirect();

        // DolarApi falla (500) -> cae en respaldo DolarVZLA con actual y anterior
        Http::fake([
            BcvSyncService::DOLARAPI_CURRENT_URL => Http::response([], 500),
            BcvSyncService::DOLARVZLA_CURRENT_URL => Http::response([
                'current' => ['date' => $today, 'usd' => 939.7554],
                'previous' => ['date' => $yesterday, 'usd' => 939.5581],
            ], 200),
        ]);

        $res = BcvSyncService::syncCurrent();
        $this->assertTrue($res['ok']);
        $this->assertSame('dolarvzla', $res['source']);
        $this->assertTrue($res['skipped_manual']);
        // Conservó la edición manual de hoy y sí creó la fecha anterior
        $this->assertSame(940.1, (float) ExchangeRate::whereDate('rate_date', $today)->value('bs_per_usd'));
        $this->assertSame(940.1, (float) Setting::get('bcv_rate'));
        $this->assertSame(939.5581, (float) ExchangeRate::whereDate('rate_date', $yesterday)->value('bs_per_usd'));
    }

    public function test_bcv_history_import_and_auto_sync_toggle(): void
    {
        $admin = $this->createUserWithRole('admin');
        $d1 = now()->subDays(6)->toDateString();
        $d2 = now()->subDays(2)->toDateString();

        Http::fake([
            BcvSyncService::DOLARAPI_HISTORY_URL => Http::response([
                ['fuente' => 'oficial', 'promedio' => 930.1111, 'fecha' => $d1],
                ['fuente' => 'oficial', 'promedio' => 935.2222, 'fecha' => $d2],
            ], 200),
        ]);

        $this->actingAs($admin)
            ->post(route('settings.bcv.sync'), ['mode' => 'history'])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        $this->assertSame(930.1111, (float) ExchangeRate::whereDate('rate_date', $d1)->value('bs_per_usd'));
        $this->assertSame(935.2222, (float) ExchangeRate::whereDate('rate_date', $d2)->value('bs_per_usd'));
        $this->assertSame(935.2222, (float) Setting::get('bcv_rate'));

        // Desactivar y reactivar auto-sync
        $this->actingAs($admin)
            ->post(route('settings.bcv.auto-sync'), ['bcv_auto_sync' => '0'])
            ->assertRedirect(route('settings.bcv.edit'));
        $this->assertFalse(BcvSyncService::isAutoSyncEnabled());

        $this->actingAs($admin)
            ->post(route('settings.bcv.auto-sync'), ['bcv_auto_sync' => '1'])
            ->assertRedirect(route('settings.bcv.edit'));
        $this->assertTrue(BcvSyncService::isAutoSyncEnabled());
    }

    public function test_supplier_invoice_and_debit_note_use_issue_date_bcv_rate_not_creation_date(): void
    {
        $admin = $this->createUserWithRole('admin');
        $supplier = $this->createSupplier();
        $today = now()->toDateString();
        $issueDate = now()->subDays(5)->toDateString();
        $olderWithoutHistory = now()->subDays(20)->toDateString();

        ExchangeRate::create(['rate_date' => $issueDate, 'bs_per_usd' => 910.0000, 'source' => 'bcv_dolarapi']);
        ExchangeRate::create(['rate_date' => $today, 'bs_per_usd' => 940.0000, 'source' => 'bcv_dolarapi']);
        Setting::set('bcv_rate', 940.0000);

        // Nota de débito en Bs emitida hace 5 días sin enviar bcv_rate_at_issue: debe usar 910 (fecha de emisión), NO 940 (hoy)
        $this->actingAs($admin)->post('/supplier-invoices', [
            'supplier_id' => $supplier->id,
            'date' => $issueDate,
            'currency' => 'VES',
            'doc_type' => 'ND',
            'affected_document' => 'FAC-001',
            'items' => [
                ['description' => 'Ajuste por flete', 'quantity' => 1, 'unit_cost' => 9100, 'tax_rate' => 0],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $nd = SupplierInvoice::latest('id')->firstOrFail();
        $this->assertSame('ND', $nd->doc_type);
        $this->assertSame(910.0, (float) $nd->bcv_rate_at_issue);
        $this->assertSame(10.0, (float) $nd->amount_usd);

        // Factura en Bs de fecha anterior sin histórico BCV y sin tasa escrita: rechaza en lugar de usar silenciosamente la tasa de hoy
        $this->actingAs($admin)->post('/supplier-invoices', [
            'supplier_id' => $supplier->id,
            'date' => $olderWithoutHistory,
            'currency' => 'VES',
            'doc_type' => 'FC',
            'items' => [
                ['description' => 'Insumo viejo', 'quantity' => 1, 'unit_cost' => 1000, 'tax_rate' => 0],
            ],
        ])->assertSessionHasErrors('bcv_rate_at_issue');
    }

    public function test_recurring_invoice_and_supplier_payment_use_their_document_date_bcv_rate(): void
    {
        $admin = $this->createUserWithRole('admin');
        $supplier = $this->createSupplier();
        $today = now()->toDateString();
        $dueDate = now()->subDays(4)->toDateString();
        $payDate = now()->subDays(2)->toDateString();

        ExchangeRate::create(['rate_date' => $dueDate, 'bs_per_usd' => 900.0000, 'source' => 'bcv_dolarapi']);
        ExchangeRate::create(['rate_date' => $payDate, 'bs_per_usd' => 920.0000, 'source' => 'bcv_dolarapi']);
        ExchangeRate::create(['rate_date' => $today, 'bs_per_usd' => 940.0000, 'source' => 'bcv_dolarapi']);
        Setting::set('bcv_rate', 940.0000);

        RecurringSupplierInvoice::create([
            'supplier_id' => $supplier->id,
            'description' => 'Alquiler mensual',
            'base_amount_usd' => 100,
            'currency' => 'VES',
            'interval' => 'monthly',
            'next_due_date' => $dueDate,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->post(route('recurring-supplier-invoices.generate'))
            ->assertRedirect();

        $generated = SupplierInvoice::latest('id')->firstOrFail();
        $this->assertSame(900.0, (float) $generated->bcv_rate_at_issue);
        $this->assertSame(90000.0, (float) $generated->amount_bs);

        // Registrar pago hecho hace 2 días sin especificar tasa: usa 920 (fecha de pago), NO 940 (hoy)
        $this->actingAs($admin)
            ->post(route('supplier-invoices.payments.store', $generated), [
                'payment_date' => $payDate,
                'amount_bs' => 46000,
                'method' => 'Transferencia Bs',
            ])
            ->assertRedirect();

        $payment = SupplierPayment::latest('id')->firstOrFail();
        $this->assertSame(920.0, (float) $payment->bcv_rate_at_payment);
    }
}
