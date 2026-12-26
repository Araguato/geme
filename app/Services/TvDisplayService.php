<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Carbon\Carbon;

/**
 * Configura y construye el payload dinámico para la Pantalla Smart TV (/tv).
 * Desactivado por defecto (opt-in por tienda en /settings/tv).
 */
class TvDisplayService
{
    public const VALID_TOPICS = ['cyber', 'tech_news', 'geme', 'humor', 'zone', 'ia', 'daily'];
    public const VALID_ZONES = ['zuata_aragua', 'venezuela', 'none'];
    public const VALID_LIVE_LAYOUTS = ['lbar', 'fullscreen'];
    public const VALID_MODES = [1, 2, 3];
    public const DEFAULT_TOPIC_WEIGHTS = [
        'cyber' => 3,
        'tech_news' => 3,
        'geme' => 3,
        'zone' => 2,
        'humor' => 1,
        'ia' => 1,
        'daily' => 1,
    ];
    public const SENIAT_DEADLINE = '2027-04-19';

    public function __construct(
        private readonly ?TvNewsFeedService $newsFeed = null
    ) {
    }

    private function newsService(): TvNewsFeedService
    {
        return $this->newsFeed ?? app(TvNewsFeedService::class);
    }

    public function isEnabled(): bool
    {
        return Setting::get('tv_display_enabled', '0') === '1';
    }

    public function getConfig(): array
    {
        $businessName = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';

        $categoryIds = json_decode((string) Setting::get('tv_display_category_ids', '[]'), true);
        if (! is_array($categoryIds)) {
            $categoryIds = [];
        }
        $categoryIds = array_values(array_unique(array_filter(array_map('intval', $categoryIds), fn ($id) => $id > 0)));

        $topics = json_decode((string) Setting::get('tv_display_topics', ''), true);
        if (! is_array($topics)) {
            $topics = self::VALID_TOPICS;
        }
        $topics = array_values(array_intersect(self::VALID_TOPICS, $topics));

        $rawWeights = json_decode((string) Setting::get('tv_display_topic_weights', ''), true);
        $topicWeights = self::DEFAULT_TOPIC_WEIGHTS;
        if (is_array($rawWeights)) {
            foreach (self::VALID_TOPICS as $tp) {
                if (isset($rawWeights[$tp])) {
                    $topicWeights[$tp] = max(1, min(4, (int) $rawWeights[$tp]));
                }
            }
        }

        $rawSources = json_decode((string) Setting::get('tv_display_news_sources', ''), true);
        if (! is_array($rawSources)) {
            $newsSources = TvNewsFeedService::validSourceKeys();
        } else {
            $newsSources = array_values(array_intersect(TvNewsFeedService::validSourceKeys(), $rawSources));
        }

        $notices = json_decode((string) Setting::get('tv_display_custom_notices', '[]'), true);
        if (! is_array($notices)) {
            $notices = [];
        }
        $notices = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $notices)));

        $zone = (string) Setting::get('tv_display_zone', 'zuata_aragua');
        if (! in_array($zone, self::VALID_ZONES, true)) {
            $zone = 'zuata_aragua';
        }

        $seconds = max(4, min(30, (int) Setting::get('tv_display_seconds', '7')));
        $every = max(2, min(20, (int) Setting::get('tv_display_interlude_every', '7')));
        $rawMode = (int) Setting::get('tv_display_mode', '3');
        $mode = in_array($rawMode, self::VALID_MODES, true) ? $rawMode : 3;

        $liveLayout = (string) Setting::get('tv_display_live_layout', 'lbar');
        if (! in_array($liveLayout, self::VALID_LIVE_LAYOUTS, true)) {
            $liveLayout = 'lbar';
        }

        return [
            'enabled' => $this->isEnabled(),
            'kicker' => trim((string) Setting::get('tv_display_kicker', $businessName . ' · TIENDA')) ?: $businessName,
            'title' => trim((string) Setting::get('tv_display_title', 'CATÁLOGO DESTACADO')) ?: 'CATÁLOGO DESTACADO',
            'subtitle' => trim((string) Setting::get('tv_display_subtitle', 'Productos disponibles en tienda y bajo pedido — Consulta a nuestro vendedor')),
            'footer_cta' => trim((string) Setting::get('tv_display_footer_cta', '¿Te interesa algún producto? Pregunta a nuestro vendedor en tienda')),
            'category_ids' => $categoryIds,
            'mode' => $mode,
            'seconds' => $seconds,
            'show_prices' => Setting::get('tv_display_show_prices', '1') === '1',
            'show_bs' => Setting::get('tv_display_show_bs', '1') === '1',
            'show_bcv_bar' => Setting::get('tv_display_show_bcv_bar', '1') === '1',
            'interludes_enabled' => Setting::get('tv_display_interludes_enabled', '1') === '1',
            'interlude_every' => $every,
            'topics' => $topics,
            'topic_weights' => $topicWeights,
            'news_sources' => $newsSources,
            'zone' => $zone,
            'weather_enabled' => Setting::get('tv_display_weather_enabled', '1') === '1',
            'custom_notices' => $notices,
            'live_enabled' => Setting::get('tv_display_live_enabled', '0') === '1',
            'live_title' => trim((string) Setting::get('tv_display_live_title', 'Transmisión en vivo')) ?: 'Transmisión en vivo',
            'live_subtitle' => trim((string) Setting::get('tv_display_live_subtitle', '')),
            'live_url' => trim((string) Setting::get('tv_display_live_url', '')),
            'live_layout' => $liveLayout,
            'live_muted' => Setting::get('tv_display_live_muted', '1') === '1',
        ];
    }

    public function saveConfig(array $data): void
    {
        Setting::set('tv_display_enabled', ! empty($data['enabled']) ? '1' : '0');
        Setting::set('tv_display_kicker', trim((string) ($data['kicker'] ?? '')));
        Setting::set('tv_display_title', trim((string) ($data['title'] ?? '')));
        Setting::set('tv_display_subtitle', trim((string) ($data['subtitle'] ?? '')));
        Setting::set('tv_display_footer_cta', trim((string) ($data['footer_cta'] ?? '')));

        $catIds = collect($data['category_ids'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        Setting::set('tv_display_category_ids', json_encode($catIds));

        $saveMode = (int) ($data['mode'] ?? 3);
        Setting::set('tv_display_mode', (string) (in_array($saveMode, self::VALID_MODES, true) ? $saveMode : 3));
        Setting::set('tv_display_seconds', (string) max(4, min(30, (int) ($data['seconds'] ?? 7))));
        Setting::set('tv_display_show_prices', ! empty($data['show_prices']) ? '1' : '0');
        Setting::set('tv_display_show_bs', ! empty($data['show_bs']) ? '1' : '0');
        Setting::set('tv_display_show_bcv_bar', ! empty($data['show_bcv_bar']) ? '1' : '0');
        Setting::set('tv_display_interludes_enabled', ! empty($data['interludes_enabled']) ? '1' : '0');
        Setting::set('tv_display_interlude_every', (string) max(2, min(20, (int) ($data['interlude_every'] ?? 7))));

        $topics = array_values(array_intersect(self::VALID_TOPICS, (array) ($data['topics'] ?? [])));
        Setting::set('tv_display_topics', json_encode($topics));

        $weights = self::DEFAULT_TOPIC_WEIGHTS;
        $incomingWeights = (array) ($data['topic_weights'] ?? []);
        foreach (self::VALID_TOPICS as $tp) {
            if (isset($incomingWeights[$tp])) {
                $weights[$tp] = max(1, min(4, (int) $incomingWeights[$tp]));
            }
        }
        Setting::set('tv_display_topic_weights', json_encode($weights));

        if (array_key_exists('news_sources', $data)) {
            $sources = array_values(array_intersect(TvNewsFeedService::validSourceKeys(), (array) $data['news_sources']));
            Setting::set('tv_display_news_sources', json_encode($sources));
        }

        $zone = (string) ($data['zone'] ?? 'zuata_aragua');
        Setting::set('tv_display_zone', in_array($zone, self::VALID_ZONES, true) ? $zone : 'zuata_aragua');
        Setting::set('tv_display_weather_enabled', ! empty($data['weather_enabled']) ? '1' : '0');

        $rawNotices = (string) ($data['custom_notices_text'] ?? '');
        $notices = collect(preg_split('/\r\n|\r|\n/', $rawNotices) ?: [])
            ->map(fn ($line) => trim($line))
            ->filter()
            ->take(10)
            ->values()
            ->all();
        Setting::set('tv_display_custom_notices', json_encode($notices));

        Setting::set('tv_display_live_enabled', ! empty($data['live_enabled']) ? '1' : '0');
        Setting::set('tv_display_live_title', trim((string) ($data['live_title'] ?? '')));
        Setting::set('tv_display_live_subtitle', trim((string) ($data['live_subtitle'] ?? '')));
        Setting::set('tv_display_live_url', trim((string) ($data['live_url'] ?? '')));
        $liveLayout = (string) ($data['live_layout'] ?? 'lbar');
        Setting::set('tv_display_live_layout', in_array($liveLayout, self::VALID_LIVE_LAYOUTS, true) ? $liveLayout : 'lbar');
        Setting::set('tv_display_live_muted', array_key_exists('live_muted', $data) ? (! empty($data['live_muted']) ? '1' : '0') : '1');
    }

    /**
     * Construye el payload JSON completo para la pantalla Smart TV.
     */
    public function buildPayload(?Carbon $now = null): array
    {
        $now = ($now ?? now())->copy()->timezone('America/Caracas');
        $config = $this->getConfig();
        $bcvRate = (float) ExchangeRateService::getRateForDate($now);
        $fallbackImg = $this->logoUrl();

        $query = Product::sellable()
            ->publicCatalog()
            ->whereNull('parent_product_id')
            ->where('price', '>', 0)
            ->with(['category', 'mainImage', 'images', 'stockItems']);

        if (! empty($config['category_ids'])) {
            $query->whereIn('category_id', $config['category_ids']);
        }

        $products = $query
            ->orderBy('category_id')
            ->orderBy('name')
            ->get()
            ->map(function (Product $p) use ($bcvRate, $fallbackImg) {
                $catFull = (string) ($p->category?->name ?? 'General');
                $sub = str_contains($catFull, '·') ? trim(explode('·', $catFull, 2)[1]) : $catFull;

                $inStock = false;
                if ($p->is_prepared) {
                    $inStock = true;
                } elseif ($p->is_stock_tracked) {
                    $inStock = (float) $p->stockItems->sum('quantity') > 0;
                }

                $priceUsd = round((float) $p->price, 2);
                $priceBs = $bcvRate > 0 ? round($priceUsd * $bcvRate, 2) : null;

                $imgPath = $p->mainImage?->path ?: $p->images->first()?->path ?: $p->image_path;
                $imgUrl = $fallbackImg;
                if (is_string($imgPath) && trim($imgPath) !== '') {
                    $imgUrl = (str_starts_with($imgPath, 'http://') || str_starts_with($imgPath, 'https://'))
                        ? $imgPath
                        : asset('storage/' . ltrim($imgPath, '/'));
                }

                $desc = trim(preg_replace('/\s+/', ' ', strip_tags((string) $p->description)) ?? '');
                if (mb_strtolower($desc) === mb_strtolower((string) $p->name)) {
                    $desc = '';
                }

                return [
                    'id' => (string) ($p->sku ?: ('P-' . $p->id)),
                    'title' => (string) $p->name,
                    'description' => mb_substr($desc, 0, 220),
                    'category' => $catFull,
                    'subcategory' => $sub,
                    'price_usd' => $priceUsd,
                    'price_bs' => $priceBs,
                    'in_stock' => $inStock,
                    'image' => $imgUrl,
                ];
            })
            ->sortBy([
                ['subcategory', 'asc'],
                ['title', 'asc'],
            ])
            ->values()
            ->all();

        $interludes = $config['interludes_enabled']
            ? $this->buildInterludes($config, $now, $bcvRate)
            : [];

        $weatherCoords = $config['zone'] === 'zuata_aragua'
            ? ['lat' => 10.207, 'lon' => -67.358, 'label' => 'Zuata, Aragua']
            : ['lat' => 10.4806, 'lon' => -66.9036, 'label' => 'Venezuela'];

        $liveResolved = $this->resolveLiveStream($config['live_url'], $config['live_muted']);

        $contentVersion = md5(json_encode([
            'config' => $config,
            'interludes' => array_map(fn ($c) => ($c['tag'] ?? '') . '|' . ($c['title'] ?? '') . '|' . ($c['image'] ?? ''), $interludes),
            'products_count' => count($products),
        ]));

        return [
            'generated_at' => $now->toIso8601String(),
            'content_version' => $contentVersion,
            'date_key' => $now->format('Y-m-d'),
            'date_label' => $this->spanishDate($now),
            'catalog_url' => preg_replace('#^https?://#', '', route('catalog.index')),
            'logo_url' => $fallbackImg,
            'bcv_rate' => $bcvRate > 0 ? round($bcvRate, 2) : null,
            'weather' => [
                'enabled' => $config['weather_enabled'],
                'lat' => $weatherCoords['lat'],
                'lon' => $weatherCoords['lon'],
                'label' => $weatherCoords['label'],
            ],
            'live' => [
                'enabled' => $config['live_enabled'] && $config['live_url'] !== '',
                'title' => $config['live_title'],
                'subtitle' => $config['live_subtitle'],
                'url' => $config['live_url'],
                'embed_url' => $liveResolved['embed_url'],
                'type' => $liveResolved['type'],
                'layout' => $config['live_layout'],
                'muted' => $config['live_muted'],
            ],
            'config' => [
                'kicker' => $config['kicker'],
                'title' => $config['title'],
                'subtitle' => $config['subtitle'],
                'footer_cta' => $config['footer_cta'],
                'mode' => $config['mode'],
                'seconds' => $config['seconds'],
                'show_prices' => $config['show_prices'],
                'show_bs' => $config['show_bs'],
                'show_bcv_bar' => $config['show_bcv_bar'],
                'interludes_enabled' => $config['interludes_enabled'],
                'interlude_every' => $config['interlude_every'],
            ],
            'stats' => [
                'products' => count($products),
                'categories' => count(array_unique(array_column($products, 'subcategory'))),
                'interludes' => count($interludes),
            ],
            'products' => $products,
            'interludes' => $interludes,
        ];
    }

    /**
     * Construye los folios dinámicos del día (rotan automáticamente según la fecha).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildInterludes(array $config, Carbon $now, float $bcvRate): array
    {
        $topics = $config['topics'];
        $zone = $config['zone'];
        $daySeed = (int) $now->format('z') + ((int) $now->format('Y') * 367);
        $daysToSeniat = (int) $now->copy()->startOfDay()->diffInDays(Carbon::parse(self::SENIAT_DEADLINE, 'America/Caracas')->startOfDay(), false);

        $art = [
            'geme' => asset('images/tv/interlude_geme_pyme.jpg'),
            'geme_cuaderno' => asset('images/tv/interlude_geme_cuaderno.jpg'),
            'geme_factura' => asset('images/tv/interlude_geme_factura.jpg'),
            'geme_tienda' => asset('images/tv/interlude_geme_tienda.jpg'),
            'geme_caja_real' => asset('images/tv/interlude_geme_caja_real.jpg'),
            'geme_libros_real' => asset('images/tv/interlude_geme_libros_real.jpg'),
            'geme_bodegon_real' => asset('images/tv/interlude_geme_bodegon_real.jpg'),
            'zuata_embalse' => asset('images/tv/interlude_zuata_embalse.jpg'),
            'zuata_fauna' => asset('images/tv/interlude_zuata_fauna.jpg'),
            'humor_battery' => asset('images/tv/interlude_humor_battery.jpg'),
            'humor_wireless' => asset('images/tv/interlude_humor_wireless.jpg'),
            'ai_wonder' => asset('images/tv/interlude_ai_wonder.jpg'),
            'cyber' => asset('images/tv/interlude_cybersecurity.jpg'),
        ];

        $pools = [];

        // 1. Avisos / Ofertas personalizadas del dueño (siempre primero para visibilidad inmediata)
        if (! empty($config['custom_notices'])) {
            $noticeCards = [];
            foreach ($config['custom_notices'] as $line) {
                $parts = explode('|', $line, 2);
                $title = count($parts) === 2 ? trim($parts[0]) : 'Aviso especial de hoy';
                $body = count($parts) === 2 ? trim($parts[1]) : $line;
                $noticeCards[] = [
                    'theme' => 'notice',
                    'tag' => 'OFERTA Y AVISO DE HOY · ' . mb_strtoupper($this->spanishShortDate($now)),
                    'title' => $title,
                    'body' => $body,
                    'cta' => 'Consulta esta promoción ahora mismo con nuestro vendedor',
                    'image' => $art['geme'],
                ];
            }
            $pools['notice'] = $noticeCards;
        }

        // 2. Tema del día / Efeméride automática
        if (in_array('daily', $topics, true)) {
            $pools['daily'] = [$this->dailyThemeCard($now, $zone, $bcvRate, $art)];
        }

        // 2b. Noticias en vivo de Ciberseguridad (fuentes abiertas fiables en español, caché 2 h)
        $enabledSources = $config['news_sources'] ?? TvNewsFeedService::validSourceKeys();
        if (in_array('cyber', $topics, true)) {
            $cyberNews = $this->newsService()->fetchForTopic('cyber', $enabledSources, 8);
            if (! empty($cyberNews)) {
                $pools['cyber'] = array_map(fn ($item) => [[
                    'theme' => 'cyber',
                    'tag' => 'CIBERSEGURIDAD · ' . mb_strtoupper($item['source']) . ' · ' . $item['date_label'],
                    'title' => $item['title'],
                    'body' => $item['summary'],
                    'cta' => 'Fuente abierta: ' . $item['source'] . ' · Actualizado automáticamente',
                    'image' => $art['cyber'],
                ]], $cyberNews);
            } else {
                // Respaldo seguro si temporalmente no hay salida externa
                $pools['cyber'] = [
                    [[
                        'theme' => 'cyber',
                        'tag' => 'CIBERSEGURIDAD · CONSEJO CLAVE',
                        'title' => 'Activa la verificación en 2 pasos (2FA)',
                        'body' => "Incluso si alguien adivina tu clave, el segundo código en tu teléfono bloquea el acceso no autorizado.",
                        'cta' => 'Protege tu WhatsApp, correo y banca hoy mismo',
                        'image' => $art['cyber'],
                    ]],
                    [[
                        'theme' => 'cyber',
                        'tag' => 'CIBERSEGURIDAD · ALERTA PHISHING',
                        'title' => 'Nunca abras enlaces urgentes de "premios" o bancos',
                        'body' => "Revisa siempre la dirección web real antes de ingresar contraseñas o códigos de confirmación.",
                        'cta' => 'La prevención es el mejor antivirus para personas y PYMEs',
                        'image' => $art['cyber'],
                    ]],
                ];
            }
        }

        // 2c. Noticias en vivo de Internet, Redes, IA y Tecnología (fuentes abiertas fiables en español)
        if (in_array('tech_news', $topics, true)) {
            $techNews = $this->newsService()->fetchForTopic('tech_news', $enabledSources, 8);
            if (! empty($techNews)) {
                $pools['tech_news'] = array_map(fn ($item) => [[
                    'theme' => 'tech_news',
                    'tag' => 'INTERNET Y TECH · ' . mb_strtoupper($item['source']) . ' · ' . $item['date_label'],
                    'title' => $item['title'],
                    'body' => $item['summary'],
                    'cta' => 'Fuente abierta: ' . $item['source'] . ' · Actualidad tecnológica',
                    'image' => $art['ai_wonder'],
                ]], $techNews);
            }
        }

        // 3. Miniseries App GEME para bodegones y comercios (muestra FÍSICAMENTE la App, Pago Móvil/TD y Libros Fiscales)
        if (in_array('geme', $topics, true)) {
            $countdownShort = $daysToSeniat > 0
                ? "Faltan {$daysToSeniat} días para el 19 de abril de 2027 (nueva norma fiscal del SENIAT)."
                : 'La nueva norma de facturación digital del SENIAT ya está vigente.';

            $pools['geme'] = [
                // Miniserie A (Visuales reales 16:9 a pantalla completa!): Pago Móvil/TD -> App GEME real -> Libros Fiscales en 1 clic
                [
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · AVISO A BODEGONES Y COMERCIOS',
                        'step_badge' => '1 / 3',
                        'title' => 'Vender por Pago Móvil o TD exige orden fiscal',
                        'body' => 'Todos los comercios que cobran por Pago Móvil o Punto de Venta (TD) deben actualizarse antes del 18 de abril.',
                        'cta' => 'Siguiente: mira cómo se ve App GEME por dentro →',
                        'image' => $art['geme_bodegon_real'],
                        'full_visual' => true,
                        'continue_group' => false,
                    ],
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · ASÍ SE VE EN TU CAJA Y CELULAR',
                        'step_badge' => '2 / 3',
                        'title' => 'App GEME cobra Pago Móvil, TD y Divisas con BCV automático',
                        'body' => 'Registra cada venta desde celular, tablet o PC y descuenta tu inventario al instante.',
                        'cta' => 'Siguiente: qué son los Libros Fiscales y cómo se entregan →',
                        'image' => $art['geme_caja_real'],
                        'full_visual' => true,
                        'continue_group' => true,
                    ],
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · LIBROS FISCALES EN 1 CLIC',
                        'step_badge' => '3 / 3',
                        'title' => 'Así arma y entrega App GEME tus Libros Fiscales',
                        'body' => 'Cada venta llena sola tus Libros de Compras, Ventas e Inventario en Bolívares listos para tu contador y el SENIAT.',
                        'cta' => '¿Tienes bodegón o tienda? Pregunta hoy al vendedor por App GEME',
                        'image' => $art['geme_libros_real'],
                        'full_visual' => true,
                        'continue_group' => true,
                    ],
                ],
                // Miniserie B: Cuenta regresiva 18 de abril + Foto a Facturas + Esta misma Pantalla TV
                [
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · FORMALÍZATE SIN ESTRÉS',
                        'step_badge' => '1 / 3',
                        'title' => '¿Cobras por Pago Móvil o TD? El 18 de abril se acerca',
                        'body' => "{$countdownShort}\n\nEmpieza hoy con App GEME y formalízate sin perder tus datos ni tus clientes.",
                        'cta' => 'Siguiente: carga facturas con una foto →',
                        'image' => $art['geme_cuaderno'],
                        'full_visual' => false,
                        'continue_group' => false,
                    ],
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · CERO COPIAR A MANO',
                        'step_badge' => '2 / 3',
                        'title' => 'Tómale una foto a la factura de tu proveedor',
                        'body' => "App GEME lee los productos y precios sola y lleva automáticamente tu libro de entradas y salidas.",
                        'cta' => 'Siguiente: vende también por WhatsApp y TV →',
                        'image' => $art['geme_factura'],
                        'full_visual' => false,
                        'continue_group' => true,
                    ],
                    [
                        'theme' => 'geme',
                        'tag' => 'APP GEME · ESTA MISMA PANTALLA TV',
                        'step_badge' => '3 / 3',
                        'title' => '¿Te gusta este TV? ¡Tu negocio puede tenerlo!',
                        'body' => "App GEME conecta tu caja, tus Libros Fiscales, tu WhatsApp y tu Smart TV.\n\nHecha para comercios en Venezuela.",
                        'cta' => 'Pide una demo gratis de 2 minutos aquí con el vendedor',
                        'image' => $art['geme_tienda'],
                        'full_visual' => false,
                        'continue_group' => true,
                    ],
                ],
            ];
        }

        // 4. Naturaleza y cultura de la zona (textos cortos y grandes para TV 32")
        if (in_array('zone', $topics, true) && $zone !== 'none') {
            $zoneCards = $this->zoneCards($zone, $art);
            $pools['zone'] = array_map(fn ($c) => [$c], $this->rotateArray($zoneCards, $daySeed % max(1, count($zoneCards))));
        }

        // 5. Humor tech (cortos, directos y fáciles de leer en 4 segundos)
        if (in_array('humor', $topics, true)) {
            $humorCards = [
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => 'El 1% de batería eterno',
                    'body' => "Del 100% al 10% vuela…\n\nPero el último 1% buscando cargador dura como un reactor nuclear.",
                    'cta' => 'Tenemos Powerbanks y cargadores rápidos bajo pedido',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => 'Física cuántica en tu bolsillo',
                    'body' => "5 segundos en el bolsillo y tus audífonos de cable arman un nudo que ni un marinero desata.",
                    'cta' => 'Libérate: pregunta por nuestros audífonos inalámbricos',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => 'El misterio del puerto USB',
                    'body' => "1er intento: no entra.\nLo volteas: tampoco.\nLo vuelves a girar igual: ¡ENTRA!",
                    'cta' => 'Por suerte existe el USB-C reversible',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => 'El secreto de todo técnico',
                    'body' => "90% se arregla apagando y encendiendo.\n\nEl otro 10%… estaba desconectado.",
                    'cta' => 'Si eso falla, ¡pregunta a nuestro vendedor!',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => '15 segundos sin Wi-Fi…',
                    'body' => "Se cae el Wi-Fi 15 segundos y de repente sales a la sala y descubres que tu familia cae súper bien.",
                    'cta' => '¿Señal débil? Tenemos antenas Wi-Fi para PC',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR',
                    'title' => 'La clave "inolvidable"',
                    'body' => "Creas una clave «facilísima»…\n\nY a los 2 días ya estás pulsando «¿Olvidaste tu contraseña?».",
                    'cta' => 'Una sonrisa también recarga baterías',
                    'image' => $art['humor_battery'],
                ],
            ];
            $pools['humor'] = array_map(fn ($c) => [$c], $this->rotateArray($humorCards, $daySeed % count($humorCards)));
        }

        // 6. Datos sorprendentes de IA y Tecnología (impacto inmediato)
        if (in_array('ia', $topics, true)) {
            $iaCards = [
                [
                    'theme' => 'ia',
                    'tag' => 'DATO IA Y TECNOLOGÍA',
                    'title' => 'Más poder que el Apolo 11',
                    'body' => "Tu celular tiene millones de veces más potencia que la computadora que llevó al hombre a la Luna en 1969.",
                    'cta' => 'El futuro ya cabe en tu mano',
                    'image' => $art['ai_wonder'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'DATO IA Y SONIDO',
                    'title' => 'IA dentro de tus audífonos',
                    'body' => "La cancelación de ruido analiza el ambiente miles de veces por segundo para dejarte solo la música.",
                    'cta' => 'Explora nuestros audífonos inalámbricos',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'INTELIGENCIA ARTIFICIAL',
                    'title' => 'Miles de años de lectura en horas',
                    'body' => "Una IA moderna aprende en horas más texto del que una persona leería en varias vidas.",
                    'cta' => 'Hoy la IA también impulsa PYMEs y comercios',
                    'image' => $art['ai_wonder'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'VISIÓN POR COMPUTADORA',
                    'title' => 'Cámaras que entienden lo que ven',
                    'body' => "Hoy tu cámara traduce carteles al instante, reconoce aves y lee facturas completas en una foto.",
                    'cta' => 'Tecnología real que ahorra tiempo',
                    'image' => $art['ai_wonder'],
                ],
            ];
            $pools['ia'] = array_map(fn ($c) => [$c], $this->rotateArray($iaCards, $daySeed % count($iaCards)));
        }

        if (isset($pools['daily'])) {
            $pools['daily'] = array_map(fn ($c) => [$c], $pools['daily']);
        }

        // Intercala bloques respetando el peso/frecuencia de cada temática (smooth weighted round-robin).
        // Las miniseries (ej. GEME 1/3 -> 2/3 -> 3/3) salen juntas con continue_group=true;
        // nunca se repiten dos bloques independientes del mismo tema seguidos cuando hay otros activos.
        $weights = $config['topic_weights'] ?? self::DEFAULT_TOPIC_WEIGHTS;
        $result = [];
        $maxBlocks = 24;

        // Avisos personalizados siempre primero
        if (! empty($pools['notice'])) {
            foreach ($pools['notice'] as $card) {
                $card['flip'] = false;
                $card['continue_group'] = false;
                $result[] = $card;
            }
            unset($pools['notice']);
        }

        $activeKeys = array_values(array_filter(
            ['cyber', 'tech_news', 'geme', 'zone', 'humor', 'ia', 'daily'],
            fn ($k) => ! empty($pools[$k])
        ));

        if (empty($activeKeys)) {
            return $result;
        }

        $poolWeights = [];
        $currentScore = [];
        $cursors = [];
        $totalWeight = 0;
        foreach ($activeKeys as $k) {
            $w = max(1, min(4, (int) ($weights[$k] ?? 1)));
            $poolWeights[$k] = $w;
            $currentScore[$k] = 0;
            $cursors[$k] = 0;
            $totalWeight += $w;
        }

        $dailyLimit = isset($pools['daily']) ? max(1, (int) ($weights['daily'] ?? 1)) : 0;
        $dailyUsed = 0;
        $lastKey = null;
        $blocksPicked = 0;

        while ($blocksPicked < $maxBlocks) {
            $eligible = array_values(array_filter($activeKeys, function ($k) use ($dailyUsed, $dailyLimit) {
                return $k !== 'daily' || $dailyUsed < $dailyLimit;
            }));
            if (empty($eligible)) {
                break;
            }

            foreach ($eligible as $k) {
                $currentScore[$k] += $poolWeights[$k];
            }

            $candidates = count($eligible) > 1
                ? array_values(array_filter($eligible, fn ($k) => $k !== $lastKey))
                : $eligible;

            usort($candidates, fn ($a, $b) => $currentScore[$b] <=> $currentScore[$a]);
            $pick = $candidates[0];
            $currentScore[$pick] -= $totalWeight;

            $pool = $pools[$pick];
            $blockSlides = $pool[$cursors[$pick] % count($pool)];
            $cursors[$pick]++;
            if ($pick === 'daily') {
                $dailyUsed++;
            }

            foreach ($blockSlides as $sIdx => $card) {
                $card['flip'] = (($blocksPicked + $sIdx) % 2) === 1;
                $card['continue_group'] = $sIdx > 0;
                $result[] = $card;
            }

            $blocksPicked++;
            $lastKey = $pick;
        }

        return $result;
    }

    private function dailyThemeCard(Carbon $now, string $zone, float $bcvRate, array $art): array
    {
        $mmdd = $now->format('m-d');
        $efemerides = [
            '01-01' => ['¡Feliz Año Nuevo!', 'Que este nuevo año traiga salud, prosperidad y grandes proyectos para tu familia y tu negocio en Aragua.', $art['zuata_embalse']],
            '01-15' => ['Día del Maestro en Venezuela', 'Hoy celebramos a quienes dedican su vida a enseñar, inspirar y construir el futuro de nuestras comunidades.', $art['zuata_fauna']],
            '02-12' => ['Día de la Juventud · Batalla de La Victoria', 'Un 12 de febrero de 1814, a minutos de Zuata, José Félix Ribas y los jóvenes estudiantes escribieron una de las páginas más valientes de nuestra historia.', $art['zuata_embalse']],
            '03-08' => ['Día Internacional de la Mujer', 'Celebramos el talento, liderazgo y empuje de las mujeres trabajadoras, emprendedoras y pilares de nuestra tierra.', $art['zuata_fauna']],
            '04-18' => ['¡Mañana entra en vigor SNAT/2026/00093!', 'Recordatorio clave para comercios y PYMEs: ordena tus libros, tasa BCV y facturación digital con GEME.', $art['geme']],
            '04-19' => ['19 de Abril · Historia y Facturación Digital', 'Fecha histórica de Venezuela y fecha clave de la Providencia SENIAT SNAT/2026/00093 para comercios modernos.', $art['geme']],
            '04-22' => ['Día Mundial de la Tierra', 'Desde el Embalse de Zuata hasta el Parque Nacional Henri Pittier: cuidar nuestra agua y biodiversidad es tarea de todos.', $art['zuata_embalse']],
            '05-01' => ['Día Internacional del Trabajador', 'Reconocemos el esfuerzo diario de trabajadores, emprendedores y comerciantes que mueven a Aragua y Venezuela.', $art['geme']],
            '05-29' => ['Día Nacional del Árbol · El Araguaney', 'Declarado Árbol Nacional en 1948, el oro amarillo del Araguaney ilumina los cerros y valles de Aragua antes de las lluvias.', $art['zuata_embalse']],
            '06-24' => ['Batalla de Carabobo', 'Conmemoramos una fecha fundamental de nuestra historia republicana en el corazón de la región central.', $art['zuata_embalse']],
            '07-05' => ['Día de la Independencia de Venezuela', 'Celebramos con orgullo nuestra historia, nuestra identidad y el trabajo creativo de nuestra gente.', $art['zuata_embalse']],
            '07-24' => ['Natalicio del Libertador Simón Bolívar', 'Recordamos hoy el nacimiento del Libertador y su paso histórico por los fértiles Valles de Aragua.', $art['zuata_embalse']],
            '10-12' => ['Día de la Resistencia Indígena', 'Recordamos la herencia ancestral que aún vive en los petroglifos y nombres de los valles de Zuata y Aragua.', $art['zuata_fauna']],
            '11-02' => ['Hoy se celebra el Baile de La Llora en Zuata', 'Patrimonio folclórico vivo de Zuata y La Victoria: música, danza circular y tradición aragüeña cada 2 de noviembre.', $art['zuata_fauna']],
            '11-18' => ['Día de la Alimentación en Venezuela', 'Celebramos los frutos de nuestra tierra aragüeña: mango, ají dulce, maíz, tomate y el esfuerzo de los agricultores de Zuata.', $art['zuata_fauna']],
            '12-24' => ['¡Feliz Nochebuena!', 'Te deseamos una Navidad llena de alegría, unión familiar y buenos momentos junto a los tuyos.', $art['zuata_embalse']],
            '12-25' => ['¡Feliz Navidad!', 'Gracias por visitarnos hoy. Te deseamos paz, salud y prosperidad en estas fiestas.', $art['zuata_embalse']],
            '12-31' => ['¡Feliz Fin de Año!', 'Gracias por acompañarnos este año. ¡Vamos con todo hacia un nuevo año lleno de metas cumplidas!', $art['ai_wonder']],
        ];

        $dateStr = $this->spanishDate($now);
        $bcvNote = $bcvRate > 0 ? ' · Tasa BCV del día: Bs. ' . number_format($bcvRate, 2, ',', '.') : '';

        if (isset($efemerides[$mmdd])) {
            [$title, $body, $img] = $efemerides[$mmdd];
        } else {
            $weekdayThemes = [
                1 => ['¡Feliz inicio de semana!', "Arranca el lunes con buena energía. Descubre novedades en tecnología y consulta nuestras opciones bajo pedido.\n\nHoy es {$dateStr}."],
                2 => ['Martes de productividad y tecnología', "Un buen accesorio o herramienta digital ahorra horas cada semana. ¡Explora nuestro catálogo Tecno!\n\nHoy es {$dateStr}."],
                3 => ['Mitad de semana en Aragua', "A mitad de semana siempre viene bien una pausa para descubrir algo útil, curioso o divertido en pantalla.\n\nHoy es {$dateStr}."],
                4 => ['Jueves de ideas y emprendimiento', "Si tienes negocio o estás emprendiendo, pregunta cómo GEME organiza ventas, inventario, BCV y libros SENIAT.\n\nHoy es {$dateStr}."],
                5 => ['¡Viernes! Que no te falte música ni batería', "Prepárate para el fin de semana con audífonos inalámbricos, cornetas, gaming y powerbanks bajo pedido.\n\nHoy es {$dateStr}."],
                6 => ['Sábado en Zuata · ¡Bienvenido!', "Gracias por pasar por nuestra tienda hoy. Si ves algo que te guste en pantalla, pregunta a nuestro vendedor.\n\nHoy es {$dateStr}."],
                0 => ['Domingo en familia y buena vibra', "Disfruta tu domingo en Aragua. Recuerda que puedes explorar todo nuestro catálogo 24/7 desde tu celular.\n\nHoy es {$dateStr}."],
            ];
            [$title, $body] = $weekdayThemes[(int) $now->dayOfWeek];
            $img = $zone === 'zuata_aragua' ? $art['zuata_embalse'] : $art['ai_wonder'];
        }

        return [
            'theme' => 'daily',
            'tag' => 'HOY · ' . mb_strtoupper($dateStr),
            'title' => $title,
            'body' => $body,
            'cta' => ($zone === 'zuata_aragua' ? 'Zuata, Aragua' : 'Bienvenido') . $bcvNote,
            'image' => $img,
            'show_weather' => true,
        ];
    }

    private function zoneCards(string $zone, array $art): array
    {
        if ($zone === 'venezuela') {
            return [
                [
                    'theme' => 'zuata',
                    'tag' => 'NATURALEZA DE VENEZUELA',
                    'title' => 'Venezuela: uno de los países más biodiversos del planeta',
                    'body' => "Con más de 1.400 especies de aves registradas, selvas nubladas, llanos, tepuyes y costas caribeñas, nuestra geografía concentra ecosistemas únicos en el mundo.",
                    'cta' => 'Cuidemos juntos nuestra riqueza natural',
                    'image' => $art['zuata_fauna'],
                ],
                [
                    'theme' => 'zuata',
                    'tag' => 'NATURALEZA DE VENEZUELA',
                    'title' => 'El Araguaney: oro vivo en nuestras montañas',
                    'body' => "Cada año, tras las primeras lluvias de temporada, el Araguaney (Handroanthus chrysanthus) se cubre por completo de flores amarillas durante pocos días inolvidables.",
                    'cta' => 'Árbol Nacional de Venezuela desde 1948',
                    'image' => $art['zuata_embalse'],
                ],
            ];
        }

        // Zuata, La Victoria y Estado Aragua (textos breves y de alto impacto para Smart TV 32")
        return [
            [
                'theme' => 'zuata',
                'tag' => 'ZUATA · ARAGUA',
                'title' => 'El "Ojo de Agua" de Zuata',
                'body' => "El Embalse de Zuata (~800 hectáreas, 40 millones de m³) nació sobre una laguna llamada \"Ojo de Agua\".",
                'cta' => 'Orgullo natural · Municipio José Félix Ribas',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'FAUNA DE ZUATA',
                'title' => 'Santuario de aves cerca de casa',
                'body' => "El Embalse de Zuata alberga al Martín Pescador Grande, la Jacana, garzas, azulejos y nuestro Turpial.",
                'cta' => 'Cuidemos la vida silvestre de Zuata',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'HISTORIA DE ZUATA',
                'title' => 'Petroglifos en nuestras montañas',
                'body' => "Las serranías de Zuata resguardan petroglifos indígenas y rutas del histórico Camino Real hacia Caracas.",
                'cta' => 'Siglos de historia viva en los Valles de Aragua',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'CULTURA DE ZUATA',
                'title' => 'Tierra fértil y Baile de La Llora',
                'body' => "A 520 m de altura crecen mangos, ají dulce y tomates.\n\nCada 2 de noviembre brilla aquí el Baile de La Llora.",
                'cta' => 'Naturaleza, cosecha y tradición aragüeña',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'ARAGUA · HENRI PITTIER',
                'title' => 'El 1er Parque Nacional del país',
                'body' => "Creado en 1937 en Aragua, Henri Pittier concentra más de 580 especies de aves — ¡más del 40% de Venezuela!",
                'cta' => 'Paso de Portachuelo: ruta famosa en el mundo',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'VALLES DE ARAGUA',
                'title' => 'Valle, montaña, historia y costa',
                'body' => "De La Victoria (1814) a la Colonia Tovar y el cacao de Chuao: vivimos en uno de los estados más diversos.",
                'cta' => 'Orgullo de nuestra tierra aragüeña',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'FLORA DE ARAGUA',
                'title' => 'Oro de Araguaney y sombra de Samán',
                'body' => "Al acabar la sequía, el Araguaney pinta de amarillo nuestros cerros y los samanes abrazan el valle.",
                'cta' => 'Naturaleza viva en José Félix Ribas',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'AGUA Y VIDA · ZUATA',
                'title' => 'De Zuata al Lago de Valencia',
                'body' => "La quebrada de Zuata alimenta al río Aragua y riega cientos de hectáreas fértiles de nuestra región.",
                'cta' => 'Cuidar nuestras quebradas es cuidar el futuro',
                'image' => $art['zuata_embalse'],
            ],
        ];
    }

    /**
     * Detecta el tipo de fuente de video (HLS .m3u8, video directo MP4/WebM o iframe WebRTC/YouTube/Owncast).
     *
     * @return array{type: string, embed_url: string}
     */
    public function resolveLiveStream(string $url, bool $muted = true): array
    {
        $url = trim($url);
        if ($url === '') {
            return ['type' => 'none', 'embed_url' => ''];
        }

        $path = strtolower((string) parse_url($url, PHP_URL_PATH));

        if (str_ends_with($path, '.m3u8')) {
            return ['type' => 'hls', 'embed_url' => $url];
        }

        if (str_ends_with($path, '.mp4') || str_ends_with($path, '.webm') || str_ends_with($path, '.ogg')) {
            return ['type' => 'video', 'embed_url' => $url];
        }

        // Opcional: si alguien pega un enlace de YouTube, convertir a embed automáticamente
        if (preg_match('#(?:youtube\.com/(?:watch\?v=|live/|embed/)|youtu\.be/)([A-Za-z0-9_-]{11})#i', $url, $m)) {
            $muteParam = $muted ? '1' : '0';

            return [
                'type' => 'iframe',
                'embed_url' => "https://www.youtube.com/embed/{$m[1]}?autoplay=1&mute={$muteParam}&rel=0",
            ];
        }

        // MediaMTX WebRTC reader (/webrtc/<stream>/), Owncast embed u otra URL HTTPS
        return ['type' => 'iframe', 'embed_url' => $url];
    }

    private function rotateArray(array $items, int $offset): array
    {
        $n = count($items);
        if ($n <= 1) {
            return $items;
        }
        $offset = $offset % $n;

        return array_merge(array_slice($items, $offset), array_slice($items, 0, $offset));
    }

    private function logoUrl(): string
    {
        $logo = trim((string) Setting::get('theme_logo_url', ''));
        if ($logo !== '') {
            return (str_starts_with($logo, 'http://') || str_starts_with($logo, 'https://'))
                ? $logo
                : url($logo);
        }

        return asset('logo-quorisk.jpg');
    }

    private function spanishDate(Carbon $date): string
    {
        $days = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $months = [
            1 => 'enero', 2 => 'febrero', 3 => 'marzo', 4 => 'abril',
            5 => 'mayo', 6 => 'junio', 7 => 'julio', 8 => 'agosto',
            9 => 'septiembre', 10 => 'octubre', 11 => 'noviembre', 12 => 'diciembre',
        ];

        return $days[(int) $date->dayOfWeek] . ' ' . $date->day . ' de ' . $months[(int) $date->month];
    }

    private function spanishShortDate(Carbon $date): string
    {
        $months = [
            1 => 'ene', 2 => 'feb', 3 => 'mar', 4 => 'abr',
            5 => 'may', 6 => 'jun', 7 => 'jul', 8 => 'ago',
            9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dic',
        ];

        return $date->day . ' ' . $months[(int) $date->month];
    }
}
