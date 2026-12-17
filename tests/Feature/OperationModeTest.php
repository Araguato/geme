<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Fiscal\FiscalManager;
use App\Services\Fiscal\OperationMode;
use App\Services\OnboardingChecklist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OperationModeTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => 'admin'])->id);

        return $user;
    }

    public function test_default_mode_is_fiscal_and_requires_rif(): void
    {
        $admin = $this->createAdmin();

        $this->assertTrue(OperationMode::isFiscal());
        $this->assertFalse(OperationMode::isPreFiscal());

        $this->actingAs($admin)
            ->post(route('settings.company.update'), [
                'operation_mode' => 'fiscal',
                'company_name' => 'Inversiones Formal C.A.',
                'company_tax_id' => '',
                'fiscal_regime' => 'ORDINARIO',
            ])
            ->assertSessionHasErrors('company_tax_id');
    }

    public function test_pre_fiscal_mode_allows_saving_without_rif_disables_fiscal_provider_and_marks_tickets(): void
    {
        $admin = $this->createAdmin();
        Setting::set('fiscal_provider', 'sandbox');

        // Cambiar a modo Pre-fiscal sin RIF
        $this->actingAs($admin)
            ->post(route('settings.company.update'), [
                'operation_mode' => 'pre_fiscal',
                'company_name' => 'Bodega Informal',
                'company_tax_id' => '',
            ])
            ->assertRedirect(route('settings.company.edit'))
            ->assertSessionHas('success');

        $this->assertTrue(OperationMode::isPreFiscal());
        // Emisión fiscal externa desactivada automáticamente en Pre-fiscal
        $this->assertFalse(FiscalManager::enabled());
        $this->assertSame('none', FiscalManager::key());

        // Onboarding reconoce empresa y paso fiscal completos en Pre-fiscal
        $steps = collect(OnboardingChecklist::steps())->keyBy('key');
        $this->assertTrue($steps['company']['done']);
        $this->assertTrue($steps['fiscal']['done']);

        // Ticket del TPV indica claramente que no tiene validez fiscal
        $order = Order::create([
            'order_number' => 'ORD-PRE-001',
            'user_id' => $admin->id,
            'type' => 'pos',
            'status' => 'completed',
            'payment_status' => 'paid',
            'subtotal' => 10,
            'tax' => 0,
            'discount' => 0,
            'total' => 10,
            'is_delivery_note' => false,
        ]);

        $this->actingAs($admin)
            ->get(route('pos.ticket', $order))
            ->assertOk()
            ->assertSee('COMPROBANTE INTERNO · SIN VALIDEZ FISCAL')
            ->assertSee('MODO PRE-FISCAL');

        // Pantallas SENIAT muestran aviso de modo Pre-fiscal
        $this->actingAs($admin)
            ->get(route('settings.fiscal.edit'))
            ->assertOk()
            ->assertSee('Modo Pre-fiscal activo');

        // Al pasar luego a Modo Fiscal con RIF, registra fecha de formalización
        $this->actingAs($admin)
            ->post(route('settings.company.update'), [
                'operation_mode' => 'fiscal',
                'company_name' => 'Bodega Formal C.A.',
                'company_tax_id' => 'J123456789',
                'fiscal_regime' => 'ORDINARIO',
            ])
            ->assertRedirect(route('settings.company.edit'));

        $this->assertTrue(OperationMode::isFiscal());
        $this->assertNotEmpty(Setting::get(OperationMode::FORMALIZED_AT_KEY));

        $this->actingAs($admin)
            ->get(route('pos.ticket', $order))
            ->assertOk()
            ->assertDontSee('COMPROBANTE INTERNO · SIN VALIDEZ FISCAL');
    }
}
