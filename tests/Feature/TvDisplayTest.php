<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Product;
use App\Models\Role;
use App\Models\User;
use App\Services\TvDisplayService;
use App\Services\TvNewsFeedService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TvDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function makeUser(string $role): User
    {
        $u = User::factory()->create();
        $u->roles()->attach(Role::firstOrCreate(['name' => $role])->id);

        return $u;
    }

    public function test_tv_display_is_disabled_by_default_and_returns_404(): void
    {
        $this->get('/tv')->assertNotFound();
        $this->get('/tv/data')->assertNotFound();
    }

    public function test_only_admin_can_access_tv_settings(): void
    {
        $this->actingAs($this->makeUser('cajero'))->get('/settings/tv')->assertForbidden();
        $this->actingAs($this->makeUser('admin'))->get('/settings/tv')->assertOk()->assertSee('Pantalla Smart TV');
    }

    public function test_admin_can_enable_and_filter_categories_with_custom_notices(): void
    {
        $admin = $this->makeUser('admin');
        $audio = Category::create(['name' => 'Tecno · Audífonos inalámbricos', 'is_active' => true, 'show_in_catalog' => true]);
        $cables = Category::create(['name' => 'Tecno · Cables', 'is_active' => true, 'show_in_catalog' => true]);

        Product::create(['name' => 'A11 Pro BT', 'sku' => 'BT-01', 'category_id' => $audio->id, 'price' => 17.24, 'is_active' => true, 'show_in_catalog' => true]);
        Product::create(['name' => 'Cable USB-C 2m', 'sku' => 'CB-01', 'category_id' => $cables->id, 'price' => 3.50, 'is_active' => true, 'show_in_catalog' => true]);

        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'kicker' => 'Carolinas · TIENDA TECNOLÓGICA',
            'title' => 'CATÁLOGO TECNO',
            'subtitle' => 'Selección destacada',
            'footer_cta' => 'Pregunta a nuestro vendedor',
            'category_ids' => [$audio->id],
            'mode' => 3,
            'seconds' => 7,
            'show_prices' => 1,
            'show_bs' => 1,
            'show_bcv_bar' => 1,
            'interludes_enabled' => 1,
            'interlude_every' => 7,
            'topics' => ['daily', 'geme', 'zone', 'humor', 'ia'],
            'zone' => 'zuata_aragua',
            'weather_enabled' => 1,
            'custom_notices_text' => "Promo del día | 10% menos en audífonos hoy\n",
        ])->assertRedirect('/settings/tv');

        $this->assertTrue(AuditLog::where('action', 'settings.tv.update')->exists());

        // Vista HTML pública disponible
        $this->get('/tv')
            ->assertOk()
            ->assertSee('Carolinas · TIENDA TECNOLÓGICA')
            ->assertSee('CATÁLOGO TECNO');

        // JSON vivo filtrado sin cables y con folios dinámicos
        $json = $this->get('/tv/data')->assertOk()->json();
        $this->assertSame(1, $json['stats']['products']);
        $this->assertSame('A11 Pro BT', $json['products'][0]['title']);

        $themes = array_column($json['interludes'], 'theme');
        $this->assertContains('notice', $themes);
        $this->assertContains('daily', $themes);
        $this->assertContains('geme', $themes);
        $this->assertContains('zuata', $themes);
        $this->assertContains('humor', $themes);
        $this->assertContains('ia', $themes);
        $this->assertSame('Promo del día', $json['interludes'][0]['title']);
    }

    public function test_daily_theme_and_rotation_adapt_to_date(): void
    {
        $service = app(TvDisplayService::class);
        $service->saveConfig([
            'enabled' => true,
            'mode' => 3,
            'seconds' => 7,
            'interludes_enabled' => true,
            'interlude_every' => 7,
            'topics' => ['daily', 'zone', 'geme'],
            'zone' => 'zuata_aragua',
        ]);

        $lloraDay = $service->buildPayload(Carbon::create(2026, 11, 2, 10, 0, 0, 'America/Caracas'));
        $lloraDaily = collect($lloraDay['interludes'])->firstWhere('theme', 'daily');
        $this->assertStringContainsString('La Llora', $lloraDaily['title']);

        $victoriaDay = $service->buildPayload(Carbon::create(2027, 2, 12, 10, 0, 0, 'America/Caracas'));
        $victoriaDaily = collect($victoriaDay['interludes'])->firstWhere('theme', 'daily');
        $this->assertStringContainsString('La Victoria', $victoriaDaily['title']);

        $gemeBodies = collect($victoriaDay['interludes'])
            ->where('theme', 'geme')
            ->pluck('body')
            ->implode("\n");
        $this->assertStringContainsString('Faltan 66 días', $gemeBodies);

        // Ningún folio TV de App GEME debe usar la sigla confusa "ERP"
        $gemeTags = collect($victoriaDay['interludes'])->where('theme', 'geme')->pluck('tag')->implode(' ');
        $this->assertStringContainsString('APP GEME', $gemeTags);
        $this->assertStringNotContainsString('ERP', $gemeTags);
    }

    public function test_live_mode_validates_url_and_serves_hls_mp4_and_webrtc_streams(): void
    {
        $admin = $this->makeUser('admin');

        // Exige URL si se activa Modo En Vivo
        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'mode' => 3,
            'seconds' => 7,
            'interlude_every' => 7,
            'zone' => 'zuata_aragua',
            'live_enabled' => 1,
            'live_url' => '',
        ])->assertSessionHasErrors('live_url');

        // Guarda transmisión propia HLS (.m3u8) en formato L-Bar
        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'mode' => 3,
            'seconds' => 7,
            'interlude_every' => 7,
            'zone' => 'zuata_aragua',
            'live_enabled' => 1,
            'live_title' => 'Torneo Esports Zuata',
            'live_subtitle' => 'En directo desde Aragua',
            'live_url' => 'https://live.quorixtech.eu/hls/live/index.m3u8',
            'live_layout' => 'lbar',
            'live_muted' => 1,
        ])->assertRedirect('/settings/tv');

        $json = $this->get('/tv/data')->assertOk()->json();
        $this->assertTrue($json['live']['enabled']);
        $this->assertSame('hls', $json['live']['type']);
        $this->assertSame('lbar', $json['live']['layout']);
        $this->assertSame('Torneo Esports Zuata', $json['live']['title']);
        $this->assertSame('https://live.quorixtech.eu/hls/live/index.m3u8', $json['live']['embed_url']);

        // Detección de formatos
        $service = app(TvDisplayService::class);
        $this->assertSame('hls', $service->resolveLiveStream('https://live.quorixtech.eu/hls/live/index.m3u8')['type']);
        $this->assertSame('video', $service->resolveLiveStream('https://tienda.quorixtech.eu/storage/charla.mp4')['type']);
        $this->assertSame('iframe', $service->resolveLiveStream('https://live.quorixtech.eu/webrtc/live/')['type']);
    }

    public function test_topic_weights_control_relative_frequency_without_consecutive_duplicates(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'mode' => 3,
            'seconds' => 7,
            'interludes_enabled' => 1,
            'interlude_every' => 7,
            'topics' => ['geme', 'zone', 'humor', 'ia'],
            'topic_weights' => [
                'geme' => 4,
                'zone' => 2,
                'humor' => 1,
                'ia' => 1,
            ],
            'zone' => 'zuata_aragua',
        ])->assertRedirect('/settings/tv');

        $json = $this->get('/tv/data')->assertOk()->json();
        $interludes = $json['interludes'];

        // Verificar bloques (miniseries con continue_group=true cuentan como 1 bloque consecutivo)
        $blockThemes = [];
        $hasGemeSeries = false;
        foreach ($interludes as $idx => $card) {
            if (! empty($card['continue_group'])) {
                if ($card['theme'] === 'geme' && ! empty($card['step_badge'])) {
                    $hasGemeSeries = true;
                }
                continue;
            }
            $blockThemes[] = $card['theme'];
        }

        $this->assertTrue($hasGemeSeries, 'GEME debe incluir miniseries consecutivas con step_badge');

        $counts = array_count_values($blockThemes);
        $this->assertGreaterThan($counts['zuata'], $counts['geme']);
        $this->assertGreaterThan($counts['humor'], $counts['zuata']);
        $this->assertGreaterThan($counts['ia'], $counts['zuata']);

        // Nunca deben aparecer dos bloques independientes del mismo tema seguidos
        for ($i = 1; $i < count($blockThemes); $i++) {
            $this->assertNotSame($blockThemes[$i - 1], $blockThemes[$i], "Bloque repetido en posición {$i}");
        }
    }

    public function test_two_product_mode_is_accepted_and_persisted(): void
    {
        $admin = $this->makeUser('admin');

        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'mode' => 2,
            'seconds' => 7,
            'interlude_every' => 7,
            'zone' => 'zuata_aragua',
        ])->assertRedirect('/settings/tv');

        $json = $this->get('/tv/data')->assertOk()->json();
        $this->assertSame(2, $json['config']['mode']);
    }

    public function test_open_rss_cybersecurity_and_tech_feeds_are_parsed_sanitized_and_included(): void
    {
        Cache::flush();

        $rssCyber = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"><channel><title>MuySeguridad</title>
  <item>
    <title>Alerta critica de phishing en WhatsApp para comercios</title>
    <description><![CDATA[<p>Expertos recomiendan activar <b>2FA</b> y verificar enlaces antes de abrirlos.</p>]]></description>
    <pubDate>Fri, 25 Dec 2026 14:00:00 +0000</pubDate>
  </item>
</channel></rss>
XML;

        $atomTech = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<feed xmlns="http://www.w3.org/2005/Atom">
  <title>Genbeta</title>
  <entry>
    <title>Como proteger tu Wi-Fi domestico y mejorar la velocidad de red</title>
    <summary type="html">&lt;p&gt;Guia practica de canales Wi-Fi y cifrado WPA3 para cualquier hogar o tienda.&lt;/p&gt;</summary>
    <updated>2026-12-25T12:00:00Z</updated>
  </entry>
</feed>
XML;

        Http::fake([
            'https://www.muyseguridad.net/*' => Http::response($rssCyber, 200),
            'https://www.genbeta.com/*' => Http::response($atomTech, 200),
            '*' => Http::response('', 500),
        ]);

        $admin = $this->makeUser('admin');
        $this->actingAs($admin)->post('/settings/tv', [
            'enabled' => 1,
            'mode' => 3,
            'seconds' => 7,
            'interludes_enabled' => 1,
            'interlude_every' => 4,
            'topics' => ['cyber', 'tech_news', 'geme'],
            'topic_weights' => ['cyber' => 4, 'tech_news' => 3, 'geme' => 2],
            'news_sources' => ['muyseguridad', 'genbeta'],
            'zone' => 'zuata_aragua',
        ])->assertRedirect('/settings/tv');

        $json = $this->get('/tv/data')->assertOk()->json();
        $interludes = collect($json['interludes']);

        $cyberCard = $interludes->firstWhere('theme', 'cyber');
        $techCard = $interludes->firstWhere('theme', 'tech_news');

        $this->assertNotNull($cyberCard);
        $this->assertStringContainsString('MUYSEGURIDAD', $cyberCard['tag']);
        $this->assertStringContainsString('Alerta critica de phishing', $cyberCard['title']);
        $this->assertStringNotContainsString('<p>', $cyberCard['body']);
        $this->assertStringNotContainsString('<b>', $cyberCard['body']);

        $this->assertNotNull($techCard);
        $this->assertStringContainsString('GENBETA', $techCard['tag']);
        $this->assertStringContainsString('proteger tu Wi-Fi', $techCard['title']);
    }
}
