<?php

namespace Tests\Feature;

use App\Mail\ErrorReportMail;
use App\Mail\MailTestMail;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Mail\MailConfigurator;
use App\Services\Mail\MailHostGuard;
use App\Services\Mail\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MailSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // DNS simulado: smtp.cliente.test es público; interno.test resuelve a red privada
        MailHostGuard::$resolver = fn (string $host) => match ($host) {
            'smtp.cliente.test' => ['203.0.113.25'],
            'interno.test' => ['10.0.0.5'],
            default => [],
        };
    }

    protected function tearDown(): void
    {
        MailHostGuard::$resolver = null;
        parent::tearDown();
    }

    private function user(string $role): User
    {
        $u = User::factory()->create(['name' => 'Admin Tienda', 'email' => $role . '@tienda.test']);
        $u->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $u;
    }

    private function save(User $admin, array $extra = [])
    {
        return $this->actingAs($admin)->post('/settings/mail', array_merge([
            'enabled' => '1',
            'host' => 'smtp.cliente.test',
            'port' => 587,
            'encryption' => 'tls',
            'username' => 'ventas@cliente.test',
            'password' => 'clave-secreta-9876',
            'from_address' => 'no-responder@cliente.test',
            'from_name' => 'Tienda Cliente',
            'reply_to' => 'ventas@cliente.test',
        ], $extra));
    }

    public function test_mail_is_not_configured_by_default_and_nothing_changes(): void
    {
        $this->assertFalse(MailSettings::isUsable());
        $this->assertFalse(MailConfigurator::apply());
        $this->assertNotSame(MailConfigurator::MAILER, config('mail.default'));
    }

    public function test_only_admin_can_open_mail_settings(): void
    {
        foreach (['contable', 'supervisor', 'vendedor', 'almacenista'] as $role) {
            $this->actingAs($this->user($role))->get('/settings/mail')->assertForbidden();
        }
        $this->actingAs($this->user('admin'))->get('/settings/mail')
            ->assertOk()
            ->assertSee('Correo (SMTP)');
    }

    public function test_password_is_stored_encrypted_never_shown_and_not_audited(): void
    {
        $admin = $this->user('admin');
        $this->save($admin)->assertRedirect('/settings/mail');

        $raw = Setting::where('key', 'mail_password')->value('value');
        $this->assertNotSame('clave-secreta-9876', $raw);
        $this->assertStringNotContainsString('secreta', $raw);
        $this->assertSame('clave-secreta-9876', MailSettings::values()['password']);

        $page = $this->actingAs($admin)->get('/settings/mail')->assertOk();
        $page->assertDontSee('clave-secreta-9876');
        $page->assertSee('••••9876');

        $log = AuditLog::where('action', 'mail.settings.update')->firstOrFail();
        $this->assertStringNotContainsString('secreta', json_encode([$log->data_before, $log->data_after]));
        $this->assertTrue($log->data_after['password_changed']);
    }

    public function test_blank_password_keeps_the_stored_one_but_is_required_the_first_time(): void
    {
        $admin = $this->user('admin');
        $this->save($admin, ['password' => ''])->assertSessionHasErrors('password');

        $this->save($admin)->assertSessionHasNoErrors();
        $this->save($admin, ['password' => '', 'from_name' => 'Otro nombre'])->assertSessionHasNoErrors();

        $this->assertSame('clave-secreta-9876', MailSettings::values()['password']);
        $this->assertSame('Otro nombre', MailSettings::values()['from_name']);
    }

    public function test_internal_hosts_and_unusual_ports_are_rejected(): void
    {
        $admin = $this->user('admin');

        $this->save($admin, ['host' => 'interno.test'])->assertSessionHasErrors('host');
        $this->save($admin, ['host' => 'srv-captain--geme-db'])->assertSessionHasErrors('host');
        $this->save($admin, ['host' => '127.0.0.1'])->assertSessionHasErrors('host');
        $this->save($admin, ['host' => '169.254.169.254'])->assertSessionHasErrors('host');
        $this->save($admin, ['host' => 'smtp.cliente.test/../x'])->assertSessionHasErrors('host');
        $this->save($admin, ['port' => 3306])->assertSessionHasErrors('port');

        $this->assertFalse(MailSettings::isUsable());
        $this->assertNull(Setting::where('key', 'mail_host')->first());
    }

    public function test_saved_settings_are_applied_to_the_default_mailer(): void
    {
        $this->save($this->user('admin'))->assertRedirect('/settings/mail');

        $this->assertTrue(MailSettings::isUsable());
        $this->assertTrue(MailConfigurator::apply());
        $this->assertSame(MailConfigurator::MAILER, config('mail.default'));
        $this->assertSame('smtp.cliente.test', config('mail.mailers.' . MailConfigurator::MAILER . '.host'));
        $this->assertSame('no-responder@cliente.test', config('mail.from.address'));
        $this->assertSame('ventas@cliente.test', config('mail.reply_to.address'));
    }

    public function test_disabled_or_incomplete_settings_send_nothing(): void
    {
        $this->save($this->user('admin'), ['enabled' => null]);

        $this->assertFalse(MailSettings::isUsable());
        $this->assertFalse(MailConfigurator::apply());
        $this->assertNotSame(MailConfigurator::MAILER, config('mail.default'));
    }

    public function test_test_mail_goes_only_to_the_admin_himself(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $this->save($admin);

        $this->actingAs($admin)->post('/settings/mail/test', ['to' => 'otro@externo.test'])
            ->assertRedirect('/settings/mail')
            ->assertSessionHas('success');

        Mail::assertSent(MailTestMail::class, fn ($m) => $m->hasTo('admin@tienda.test') && !$m->hasTo('otro@externo.test'));
    }

    public function test_test_mail_requires_a_complete_active_configuration(): void
    {
        Mail::fake();

        $this->actingAs($this->user('admin'))->post('/settings/mail/test')
            ->assertSessionHas('error');

        Mail::assertNothingSent();
    }

    public function test_disable_deletes_the_account_and_the_password(): void
    {
        $admin = $this->user('admin');
        $this->save($admin);

        $this->actingAs($admin)->post('/settings/mail/disable')->assertRedirect('/settings/mail');

        $this->assertSame(0, Setting::where('key', 'like', 'mail\_%')->count());
        $this->assertFalse(MailSettings::isUsable());
        $this->assertNotNull(AuditLog::where('action', 'mail.disable')->first());
    }

    public function test_error_report_is_not_sent_without_store_mail_or_support_address(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $payload = ['subject' => 'Falla', 'description' => 'No carga el TPV'];

        // Sin correo configurado
        config(['mail.support_address' => 'soporte@proveedor.test']);
        $this->actingAs($admin)->post('/error-report', $payload)->assertSessionHas('error');

        // Con correo, pero sin dirección de soporte
        $this->save($admin);
        config(['mail.support_address' => null]);
        $this->actingAs($admin)->post('/error-report', $payload)->assertSessionHas('error');

        Mail::assertNothingSent();
    }

    public function test_error_report_goes_to_the_configured_support_address(): void
    {
        Mail::fake();
        $admin = $this->user('admin');
        $this->save($admin);
        config(['mail.support_address' => 'soporte@proveedor.test']);

        $this->actingAs($admin)->post('/error-report', ['subject' => 'Falla', 'description' => 'No carga el TPV'])
            ->assertSessionHas('status');

        Mail::assertSent(ErrorReportMail::class, fn ($m) => $m->hasTo('soporte@proveedor.test'));
    }
}
