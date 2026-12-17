<?php

namespace Tests\Feature;

use App\Models\CashShift;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\PagoMovilReport;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\PagoMovil\PagoMovilService;
use App\Services\PreorderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PagoMovilPortalTest extends TestCase
{
    use RefreshDatabase;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $cat = Category::create(['name' => 'General', 'is_active' => true, 'show_in_catalog' => true]);
        $this->product = Product::create([
            'category_id' => $cat->id,
            'name' => 'Teclado Mecánico',
            'price' => 20.00,
            'tax_rate' => 0,
            'is_active' => true,
            'show_in_catalog' => true,
            'is_stock_tracked' => false,
        ]);

        Setting::set('bcv_rate', '940.000000');
        ExchangeRate::create([
            'rate_date' => now()->toDateString(),
            'bs_per_usd' => 940.0000,
            'source' => 'bcv_dolarapi',
        ]);
    }

    private function createUserWithRole(string $roleName, bool $withShift = false): User
    {
        $user = User::factory()->create();
        $user->roles()->attach(Role::firstOrCreate(['name' => $roleName])->id);

        if ($withShift) {
            CashShift::create([
                'user_id' => $user->id,
                'opened_at' => now(),
                'opening_amount' => 0,
                'status' => 'open',
            ]);
        }

        return $user;
    }

    private function createWebOrder(string $doc = 'V12345678', bool $isPresupuesto = false): Order
    {
        $line = PreorderService::line($this->product, 1, 20.00);

        return PreorderService::create([
            'customer_name' => 'Carlos Pérez',
            'customer_document' => $doc,
            'customer_phone' => '04141234567',
            'delivery_method' => 'pickup',
            'is_presupuesto' => $isPresupuesto,
        ], [$line], 'online');
    }

    public function test_admin_can_configure_pagomovil_and_customer_can_lookup_and_report_payment(): void
    {
        $admin = $this->createUserWithRole('admin');
        $cashier = $this->createUserWithRole('cajero', true);

        // 1. Configurar datos de Pago Móvil del comercio
        $this->actingAs($admin)
            ->post(route('preorders.settings'), [
                'business_whatsapp' => '0414 9998877',
                'pagomovil_bank' => '0102',
                'pagomovil_document' => 'J123456789',
                'pagomovil_phone' => '0414 9998877',
                'pagomovil_holder' => 'Quorix Tech C.A.',
                'pagomovil_driver' => 'manual',
            ])
            ->assertRedirect(route('preorders.index'))
            ->assertSessionHas('success');

        $this->assertTrue(PagoMovilService::isConfigured());

        $order = $this->createWebOrder('V20123456');

        // 2. Acceso sin verificar cédula redirige al buscador
        $this->get(route('public.pagomovil.show', $order->order_number))
            ->assertRedirect(route('public.pagomovil.lookup', ['pedido' => $order->order_number]));

        // Cédula incorrecta es rechazada
        $this->post(route('public.pagomovil.find'), [
            'order_number' => $order->order_number,
            'customer_document' => 'V99999999',
        ])->assertSessionHasErrors('order_number');

        // Cédula correcta autoriza el portal del pedido
        $this->post(route('public.pagomovil.find'), [
            'order_number' => $order->order_number,
            'customer_document' => 'V-20.123.456',
        ])->assertRedirect(route('public.pagomovil.show', $order->order_number));

        $this->get(route('public.pagomovil.show', $order->order_number))
            ->assertOk()
            ->assertSee('0102')
            ->assertSee('J123456789')
            ->assertSee('18.800,00'); // 20 USD * 940 Bs/USD

        // 3. Cliente reporta su Pago Móvil
        $this->post(route('public.pagomovil.store', $order->order_number), [
            'payer_bank' => '0134',
            'payer_document' => 'V20123456',
            'payer_phone' => '04141234567',
            'reference' => '0098765432',
            'payment_date' => now()->toDateString(),
            'amount_bs' => '18800.00',
            'notes' => 'Pago completo',
        ])
            ->assertRedirect(route('public.pagomovil.show', $order->order_number))
            ->assertSessionHas('success');

        $report = PagoMovilReport::firstOrFail();
        $this->assertSame(PagoMovilReport::STATUS_PENDING, $report->status);
        $this->assertSame('0098765432', $report->reference);
        $this->assertSame(0, Payment::count()); // Aún no toca caja hasta confirmación

        // 4. Duplicar los mismos últimos 6 dígitos en otro pedido se bloquea inmediatamente
        $secondOrder = $this->createWebOrder('V20123456');
        $this->post(route('public.pagomovil.find'), [
            'order_number' => $secondOrder->order_number,
            'customer_document' => 'V20123456',
        ])->assertRedirect();

        $this->post(route('public.pagomovil.store', $secondOrder->order_number), [
            'payer_bank' => '0134',
            'payer_document' => 'V20123456',
            'payer_phone' => '04141234567',
            'reference' => '8765432', // mismos últimos 6+ dígitos
            'payment_date' => now()->toDateString(),
            'amount_bs' => '18800.00',
        ])->assertSessionHasErrors('reference');

        // 5. Personal ve el aviso en /pedidos y aprueba en 1 clic en su turno de caja
        $this->actingAs($cashier)
            ->get(route('preorders.index'))
            ->assertOk()
            ->assertSee('Pago reportado (1)');

        $this->actingAs($cashier)
            ->post(route('preorders.pagomovil.approve', [$order, $report]))
            ->assertRedirect(route('preorders.show', $order))
            ->assertSessionHas('success');

        $report->refresh();
        $this->assertSame(PagoMovilReport::STATUS_VERIFIED, $report->status);
        $this->assertNotNull($report->payment_id);
        $this->assertSame(1, Payment::count());
        $this->assertSame(20.0, (float) Payment::first()->amount);
    }

    public function test_rejected_report_frees_reference_and_presupuesto_cannot_accept_reports(): void
    {
        $cashier = $this->createUserWithRole('cajero', true);
        $order = $this->createWebOrder('V11223344');

        $this->post(route('public.pagomovil.find'), [
            'order_number' => $order->order_number,
            'customer_document' => 'V11223344',
        ])->assertRedirect();

        $this->post(route('public.pagomovil.store', $order->order_number), [
            'payer_bank' => '0105',
            'payer_document' => 'V11223344',
            'payer_phone' => '04121112233',
            'reference' => '55443322',
            'payment_date' => now()->toDateString(),
            'amount_bs' => '9400.00',
        ])->assertRedirect();

        $report = PagoMovilReport::firstOrFail();

        // Rechazar por motivo claro
        $this->actingAs($cashier)
            ->post(route('preorders.pagomovil.reject', [$order, $report]), [
                'reason' => 'Monto incorrecto en banco',
            ])
            ->assertRedirect(route('preorders.show', $order))
            ->assertSessionHas('success');

        $this->assertSame(PagoMovilReport::STATUS_REJECTED, $report->fresh()->status);

        // Tras rechazo, el cliente puede reenviar con la referencia corregida
        $this->post(route('public.pagomovil.find'), [
            'order_number' => $order->order_number,
            'customer_document' => 'V11223344',
        ])->assertRedirect();

        $this->post(route('public.pagomovil.store', $order->order_number), [
            'payer_bank' => '0105',
            'payer_document' => 'V11223344',
            'payer_phone' => '04121112233',
            'reference' => '55443322',
            'payment_date' => now()->toDateString(),
            'amount_bs' => '18800.00',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(2, PagoMovilReport::count());

        // Un presupuesto no admite reportes de pago hasta convertirse en pedido
        $presupuesto = $this->createWebOrder('V11223344', true);
        $this->post(route('public.pagomovil.find'), [
            'order_number' => $presupuesto->order_number,
            'customer_document' => 'V11223344',
        ])->assertRedirect();

        $this->post(route('public.pagomovil.store', $presupuesto->order_number), [
            'payer_bank' => '0105',
            'payer_document' => 'V11223344',
            'payer_phone' => '04121112233',
            'reference' => '99887766',
            'payment_date' => now()->toDateString(),
            'amount_bs' => '18800.00',
        ])->assertSessionHasErrors('order');
    }
}
