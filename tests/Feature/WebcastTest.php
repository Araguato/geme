<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\User;
use App\Models\WebcastMessage;
use App\Services\WebcastService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebcastTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $u;
    }

    public function test_webcast_is_disabled_by_default_and_returns_404(): void
    {
        $this->get('/webcast')->assertNotFound();
        $this->get('/webcast/state')->assertNotFound();
        $this->postJson('/webcast/messages', [
            'author_name' => 'María',
            'body' => 'Hola',
        ])->assertNotFound();
    }

    public function test_only_admin_can_access_webcast_settings_and_moderation(): void
    {
        $cajero = $this->makeUser('cajero');
        $admin = $this->makeUser('admin');

        $this->actingAs($cajero)->get('/settings/webcast')->assertForbidden();
        $this->actingAs($cajero)->get('/settings/webcast/studio')->assertForbidden();
        $this->actingAs($admin)->get('/settings/webcast')->assertOk()->assertSee('Sala Webcast');
        $this->actingAs($admin)->get('/settings/webcast/studio')
            ->assertOk()
            ->assertSee('Estudio Webcast')
            ->assertSee('Compartir Navegador / Pantalla');
    }

    public function test_guest_can_view_and_comment_without_login_and_private_contact_is_not_leaked(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/settings/webcast', [
            'enabled' => 1,
            'is_live' => 1,
            'chat_enabled' => 1,
            'title' => 'Demo en Vivo App GEME',
            'subtitle' => 'Presentación para comercios',
            'stream_url' => 'https://live.quorixtech.eu/hls/live/evento/index.m3u8',
            'welcome_message' => '¡Bienvenidos a la demo!',
            'cta_label' => 'Pedir demo',
            'cta_url' => 'https://wa.me/584121234567',
        ])->assertRedirect('/settings/webcast');

        $this->assertTrue(AuditLog::where('action', 'settings.webcast.update')->exists());

        // Logout so we test purely as an unauthenticated guest
        auth()->logout();

        $this->get('/webcast')
            ->assertOk()
            ->assertSee('Demo en Vivo App GEME');

        $postRes = $this->postJson('/webcast/messages', [
            'author_name' => 'Carlos · Bodegón Aragua',
            'author_contact' => '0412-9998877',
            'body' => '¿Funciona con Pago Móvil y tasa BCV?',
        ])->assertCreated();

        $postRes->assertJsonPath('ok', true);
        $postRes->assertJsonPath('message.author_name', 'Carlos · Bodegón Aragua');
        $postRes->assertJsonPath('message.is_host', false);
        $postRes->assertJsonMissing(['author_contact' => '0412-9998877']);

        // Verify state payload exposes public message & HLS mode, never private contact
        $state = $this->getJson('/webcast/state?v=guest_abc123')->assertOk()->json();
        $this->assertTrue($state['is_live']);
        $this->assertSame('hls', $state['stream_kind']);
        $this->assertCount(1, $state['messages']);
        $this->assertArrayNotHasKey('author_contact', $state['messages'][0]);
        $this->assertArrayNotHasKey('ip_address', $state['messages'][0]);

        // Admin sees private contact in moderation panel
        $this->actingAs($admin)
            ->get('/settings/webcast')
            ->assertOk()
            ->assertSee('0412-9998877')
            ->assertSee('¿Funciona con Pago Móvil y tasa BCV?');
    }

    public function test_admin_can_post_as_host_pin_hide_clear_and_pause_chat(): void
    {
        $admin = $this->makeUser('admin');
        $service = app(WebcastService::class);
        $service->saveConfig([
            'enabled' => true,
            'is_live' => true,
            'chat_enabled' => false,
            'title' => 'Webcast Moderado',
            'stream_url' => 'https://live.quorixtech.eu/webrtc/live/',
        ]);

        // Guest blocked when chat is paused
        $this->postJson('/webcast/messages', [
            'author_name' => 'Visitante',
            'body' => 'Intento mientras está pausado',
        ])->assertForbidden();

        // Admin can still post as Host
        $hostRes = $this->actingAs($admin)->postJson('/webcast/messages', [
            'author_name' => 'Presentador GEME',
            'body' => 'En 2 minutos abrimos preguntas.',
        ])->assertCreated();

        $msgId = $hostRes->json('message.id');
        $this->assertTrue($hostRes->json('message.is_host'));

        // Pin message
        $this->actingAs($admin)
            ->postJson("/settings/webcast/messages/{$msgId}/pin")
            ->assertOk()
            ->assertJsonPath('is_pinned', true);

        $state = $this->getJson('/webcast/state')->assertOk()->json();
        $this->assertSame('iframe', $state['stream_kind']);
        $this->assertSame($msgId, $state['pinned']['id']);

        // Hide message
        $this->actingAs($admin)
            ->postJson("/settings/webcast/messages/{$msgId}/hide")
            ->assertOk();

        $stateAfterHide = $this->getJson('/webcast/state')->assertOk()->json();
        $this->assertEmpty($stateAfterHide['messages']);
        $this->assertNull($stateAfterHide['pinned']);

        // Create two more and clear all
        WebcastMessage::create(['author_name' => 'Ana', 'body' => 'Pregunta 1']);
        WebcastMessage::create(['author_name' => 'Luis', 'body' => 'Pregunta 2']);

        $this->actingAs($admin)
            ->post('/settings/webcast/messages/clear')
            ->assertRedirect('/settings/webcast');

        $this->assertSame(0, WebcastMessage::visible()->count());
        $this->assertTrue(AuditLog::where('action', 'webcast.messages.clear')->exists());
    }
}
