<?php

namespace Tests\Feature;

use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_can_save_rate_for_specific_past_date_without_overwriting_today_rate(): void
    {
        $admin = $this->createUserWithRole('admin');
        $today = now()->toDateString();
        $pastDate = now()->subDays(5)->toDateString();

        // Guardar tasa de hoy
        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $today,
                'bcv_rate' => '924.353400',
            ])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        $this->assertSame(924.3534, (float) Setting::get('bcv_rate'));

        // Guardar tasa para una fecha pasada
        $this->actingAs($admin)
            ->post('/settings/bcv', [
                'rate_date' => $pastDate,
                'bcv_rate' => '910.125000',
            ])
            ->assertRedirect(route('settings.bcv.edit'))
            ->assertSessionHas('success');

        // La fecha pasada quedó guardada y la tasa vigente del TPV no se sobrescribió
        $pastRow = ExchangeRate::whereDate('rate_date', $pastDate)->first();
        $this->assertNotNull($pastRow);
        $this->assertSame(910.125, (float) $pastRow->bs_per_usd);
        $this->assertSame(924.3534, (float) Setting::get('bcv_rate'));

        // Corregir la misma fecha pasada actualiza el registro sin duplicarlo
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
}
