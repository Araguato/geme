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
    public const VALID_TOPICS = ['geme', 'humor', 'zone', 'ia', 'daily'];
    public const VALID_ZONES = ['zuata_aragua', 'venezuela', 'none'];
    public const VALID_LIVE_LAYOUTS = ['lbar', 'fullscreen'];
    public const VALID_MODES = [1, 2, 3];
    public const DEFAULT_TOPIC_WEIGHTS = [
        'daily' => 1,
        'zone' => 2,
        'humor' => 1,
        'ia' => 1,
        'geme' => 2,
    ];
    public const SENIAT_DEADLINE = '2027-04-19';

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

        return [
            'generated_at' => $now->toIso8601String(),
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
            'zuata_embalse' => asset('images/tv/interlude_zuata_embalse.jpg'),
            'zuata_fauna' => asset('images/tv/interlude_zuata_fauna.jpg'),
            'humor_battery' => asset('images/tv/interlude_humor_battery.jpg'),
            'humor_wireless' => asset('images/tv/interlude_humor_wireless.jpg'),
            'ai_wonder' => asset('images/tv/interlude_ai_wonder.jpg'),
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

        // 3. Folios GEME ERP para PYMEs + cuenta regresiva SENIAT SNAT/2026/00093
        if (in_array('geme', $topics, true)) {
            $countdownLine = $daysToSeniat > 0
                ? "Faltan {$daysToSeniat} días para el 19 de abril de 2027 (Providencia SENIAT SNAT/2026/00093)."
                : 'La Providencia SENIAT SNAT/2026/00093 de facturación digital ya está vigente.';

            $pools['geme'] = [
                [
                    'theme' => 'geme',
                    'tag' => 'GEME ERP · TU PYME AL DÍA ANTES DEL 18 DE ABRIL',
                    'title' => '¿Tienes una PYME? Prepárate antes del 18 de abril',
                    'body' => "{$countdownLine}\n\nCon GEME empiezas hoy en Modo Pre-fiscal y pasas a Modo Fiscal sin perder tu inventario, tus precios ni tus clientes.",
                    'cta' => 'Pregunta hoy al vendedor por GEME — Software diseñado para comercios en Venezuela',
                    'image' => $art['geme'],
                ],
                [
                    'theme' => 'geme',
                    'tag' => 'GEME ERP · PUNTO DE VENTA INTELIGENTE',
                    'title' => 'Adiós a la calculadora: tasa BCV automática en tu caja',
                    'body' => "GEME sincroniza la tasa oficial del BCV automáticamente, cobra en USD y Bolívares al segundo y valida el RIF con el Módulo 11 del SENIAT.\n\nCaja por turno, notas de entrega y control real de stock.",
                    'cta' => 'Ideal para tiendas, bodegas, ferreterías y emprendedores · Consulta hoy',
                    'image' => $art['geme'],
                ],
                [
                    'theme' => 'geme',
                    'tag' => 'GEME ERP · INTELIGENCIA ARTIFICIAL APLICADA',
                    'title' => 'Toma una foto a la factura del proveedor… ¡y listo!',
                    'body' => "Con la lectura inteligente OCR/IA de GEME, una foto o PDF de tu factura de compra se convierte automáticamente en productos, costos y cuentas por pagar.\n\nAprende tus productos y evita errores de teclado.",
                    'cta' => 'Ahorra horas cada semana en tu negocio · Pide una demo de GEME aquí',
                    'image' => $art['ai_wonder'],
                ],
                [
                    'theme' => 'geme',
                    'tag' => 'GEME ERP · CUMPLIMIENTO SENIAT',
                    'title' => 'Libros fiscales e inventario listos ante inspecciones',
                    'body' => "GEME genera Libro Electrónico de Compras y Ventas en Bs. (XML), Libro de Inventario Art. 177 RLISR, Notas de Crédito con cadena criptográfica SHA-256 y reporte PDF de contingencias.",
                    'cta' => 'Ordena y formaliza tu PYME sin estrés · Pregunta al vendedor por GEME',
                    'image' => $art['geme'],
                ],
                [
                    'theme' => 'geme',
                    'tag' => 'GEME ERP · TU TIENDA ONLINE 24/7',
                    'title' => 'Tu catálogo web, WhatsApp Business y Pantalla TV en 1 clic',
                    'body' => "Con GEME publicas tu tienda online propia, sincronizas tu catálogo con WhatsApp Business, recibes comprobantes de Pago Móvil y muestras tus productos en tu Smart TV sin comisiones por venta.",
                    'cta' => 'Esta pantalla también corre en GEME · Solicita tu demo en 3 minutos',
                    'image' => $art['geme'],
                ],
            ];
        }

        // 4. Naturaleza y cultura de la zona (banco amplio que rota cada día!)
        if (in_array('zone', $topics, true) && $zone !== 'none') {
            $zoneCards = $this->zoneCards($zone, $art);
            $pools['zone'] = $this->rotateArray($zoneCards, $daySeed % max(1, count($zoneCards)));
        }

        // 5. Humor tech (rota cada día!)
        if (in_array('humor', $topics, true)) {
            $humorCards = [
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'El 1% de batería más largo de la historia',
                    'body' => "Tu teléfono baja del 100% al 10% en un abrir y cerrar de ojos…\n\nPero ese último 1% mientras corres buscando un cargador aguanta como si llevara un reactor nuclear por dentro.",
                    'cta' => '¿Te ha pasado? Tenemos cargadores rápidos y Powerbanks bajo pedido',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'Física avanzada dentro de tu bolsillo',
                    'body' => "Guardas unos audífonos con cable apenas 5 segundos en el bolsillo…\n\nY salen atados con un nudo tan complejo que ni un marinero con 30 años de experiencia logra desatar.",
                    'cta' => 'Libérate de los nudos: pregunta por nuestros audífonos inalámbricos',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'El misterio cuántico del puerto USB',
                    'body' => "Primer intento: no entra.\nLo volteas: tampoco entra.\nLo vuelves a girar exactamente como estaba al principio: ¡ENTRA!\n\nConfirmado: los puertos USB existen en 4 dimensiones.",
                    'cta' => 'Por suerte existe el USB-C reversible… y tenemos adaptadores bajo pedido',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'El secreto oficial de todo técnico',
                    'body' => "El 90% de los problemas de tecnología se resuelven apagando y volviendo a encender el equipo.\n\nEl otro 10%… era que el enchufe estaba desconectado.",
                    'cta' => 'Y si eso tampoco funciona, ¡pregunta a nuestro vendedor! Te ayudamos',
                    'image' => $art['humor_battery'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'Cuando se cae el Wi-Fi por 15 segundos…',
                    'body' => "El ser humano puede pasar horas concentrado en su pantalla…\n\nPero apenas se cae el Wi-Fi 15 segundos, sale a la sala, conversa con su familia y descubre que son personas muy agradables.",
                    'cta' => '¿Señal débil en tu PC? Pregunta por nuestras antenas Wi-Fi y adaptadores',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'humor',
                    'tag' => 'PAUSA PARA SONREÍR · HUMOR TECH',
                    'title' => 'La contraseña que "nunca se me va a olvidar"',
                    'body' => "Creas una contraseña nueva con mayúsculas, números y símbolos pensando: «esta es facilísima».\n\nDos días después estás haciendo clic en «¿Olvidaste tu contraseña?» por quinta vez.",
                    'cta' => 'Una sonrisa al día también recarga baterías',
                    'image' => $art['humor_battery'],
                ],
            ];
            $pools['humor'] = $this->rotateArray($humorCards, $daySeed % count($humorCards));
        }

        // 6. Datos sorprendentes de IA y Tecnología (rota cada día!)
        if (in_array('ia', $topics, true)) {
            $iaCards = [
                [
                    'theme' => 'ia',
                    'tag' => 'DATO SORPRENDENTE · IA Y TECNOLOGÍA',
                    'title' => 'Llevas en el bolsillo más poder que el Apolo 11',
                    'body' => "El teléfono que cargas hoy en tu mano tiene millones de veces más potencia de cálculo que la computadora que llevó al ser humano a la Luna en 1969.\n\nHoy esa capacidad corre Inteligencia Artificial al instante.",
                    'cta' => 'El futuro ya no está en el espacio: está en tus manos',
                    'image' => $art['ai_wonder'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'DATO SORPRENDENTE · IA Y SONIDO',
                    'title' => 'La IA ya trabaja en silencio dentro de tus audífonos',
                    'body' => "Los sistemas modernos de cancelación de ruido usan algoritmos inteligentes que analizan el entorno miles de veces por segundo para anular el ruido de la calle y dejar nítida solo tu música o tu voz.",
                    'cta' => 'Tecnología inteligente disponible hoy en nuestro catálogo',
                    'image' => $art['humor_wireless'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'DATO SORPRENDENTE · INTELIGENCIA ARTIFICIAL',
                    'title' => 'Miles de años de lectura en pocas horas',
                    'body' => "Una red neuronal moderna procesa en horas más textos e imágenes de los que una persona podría leer en varias vidas completas.\n\nHoy ayuda a médicos, agricultores y comercios a tomar mejores decisiones.",
                    'cta' => 'La IA ya no es solo para grandes empresas: también impulsa PYMEs',
                    'image' => $art['ai_wonder'],
                ],
                [
                    'theme' => 'ia',
                    'tag' => 'DATO SORPRENDENTE · VISIÓN POR COMPUTADORA',
                    'title' => 'Tu cámara ya entiende lo que ve en menos de un segundo',
                    'body' => "Hoy la Inteligencia Artificial traduce carteles en tiempo real, identifica plantas y aves en el campo y lee facturas comerciales completas con una sola foto desde el celular.",
                    'cta' => 'Tecnología práctica que ahorra tiempo todos los días',
                    'image' => $art['ai_wonder'],
                ],
            ];
            $pools['ia'] = $this->rotateArray($iaCards, $daySeed % count($iaCards));
        }

        // Intercala las distintas temáticas respetando el peso/frecuencia de cada una (smooth weighted round-robin)
        // y evitando repetir dos folios de la misma temática seguidos cuando hay otras activas.
        $weights = $config['topic_weights'] ?? self::DEFAULT_TOPIC_WEIGHTS;
        $result = [];
        $maxCards = 24;

        // Avisos personalizados siempre aparecen primero (alta visibilidad)
        if (! empty($pools['notice'])) {
            foreach ($pools['notice'] as $card) {
                $card['flip'] = (count($result) % 2) === 1;
                $result[] = $card;
                if (count($result) >= $maxCards) {
                    return $result;
                }
            }
            unset($pools['notice']);
        }

        $activeKeys = array_values(array_filter(
            ['geme', 'zone', 'humor', 'ia', 'daily'],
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

        // Asegura que "daily" (tema del día) aparezca al menos una vez temprano sin dominar la repetición si solo tiene 1 tarjeta
        $dailyLimit = isset($pools['daily']) ? max(1, (int) ($weights['daily'] ?? 1)) : 0;
        $dailyUsed = 0;
        $lastKey = null;

        while (count($result) < $maxCards) {
            $eligible = array_values(array_filter($activeKeys, function ($k) use ($dailyUsed, $dailyLimit) {
                return $k !== 'daily' || $dailyUsed < $dailyLimit;
            }));
            if (empty($eligible)) {
                break;
            }

            foreach ($eligible as $k) {
                $currentScore[$k] += $poolWeights[$k];
            }

            // Elegir mayor score acumulado, evitando repetir el tema anterior si hay alternativas
            $candidates = count($eligible) > 1
                ? array_values(array_filter($eligible, fn ($k) => $k !== $lastKey))
                : $eligible;

            usort($candidates, fn ($a, $b) => $currentScore[$b] <=> $currentScore[$a]);
            $pick = $candidates[0];
            $currentScore[$pick] -= $totalWeight;

            $pool = $pools[$pick];
            $card = $pool[$cursors[$pick] % count($pool)];
            $cursors[$pick]++;
            if ($pick === 'daily') {
                $dailyUsed++;
            }

            $card['flip'] = (count($result) % 2) === 1;
            $result[] = $card;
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

        // Zuata, La Victoria y Estado Aragua
        return [
            [
                'theme' => 'zuata',
                'tag' => 'NATURALEZA SORPRENDENTE · ZUATA, ARAGUA',
                'title' => '¿Sabías que Zuata nació sobre un "Ojo de Agua"?',
                'body' => "El Embalse de Zuata (culminado en los años 40) abarca ~800 hectáreas y fue diseñado para almacenar 40 millones de m³ de agua.\n\nSu laguna natural original sorprendió tanto a los primeros exploradores que la llamaron \"Ojo de Agua\".",
                'cta' => 'Orgullo natural de Zuata · Municipio José Félix Ribas, Aragua',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'NATURALEZA SORPRENDENTE · ZUATA, ARAGUA',
                'title' => 'Un santuario de aves a minutos de casa',
                'body' => "El Embalse de Zuata y los valles aragüeños son refugio del Martín Pescador Grande, la Jacana, garzas blancas, patos güiriris, azulejos y nuestro Turpial.\n\nUn humedal vivo en el corazón de Aragua.",
                'cta' => 'Cuidemos la fauna y los paisajes de nuestra Parroquia Zuata',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'HISTORIA Y NATURALEZA · ZUATA, ARAGUA',
                'title' => 'Petroglifos ancestrales en nuestras montañas',
                'body' => "Las serranías que rodean los valles de Zuata resguardan petroglifos indígenas prehispánicos y antiguos tramos del histórico Camino Real hacia Caracas.\n\nSiglos de historia natural y humana abrazan nuestro valle.",
                'cta' => 'Parroquia Zuata · Patrimonio histórico de los Valles de Aragua',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'CULTURA Y COSECHA · ZUATA, ARAGUA',
                'title' => 'A 520 metros de altura: tierra fértil y Baile de La Llora',
                'body' => "Los suelos aluviales de Zuata alimentan cosechas de mango, ají dulce, tomate y pimentón entre bosques secos y selvas de galería.\n\nY cada 2 de noviembre brilla aquí una joya folclórica: el Baile de La Llora.",
                'cta' => 'Zuata, Aragua · Naturaleza, cosecha y tradición que nos une',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'ORGULLO DE ARAGUA · HENRI PITTIER',
                'title' => 'Aragua alberga el primer Parque Nacional de Venezuela',
                'body' => "Creado en 1937, el Parque Nacional Henri Pittier protege selvas nubladas y costas caribeñas, y concentra más de 580 especies de aves — ¡más del 40% de todas las aves del país!",
                'cta' => 'El Paso de Portachuelo en Aragua es ruta migratoria famosa en el mundo',
                'image' => $art['zuata_fauna'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'CULTURA DE NUESTRA ZONA · LA VICTORIA',
                'title' => 'Valles de Aragua: tierra de historia y cacao de clase mundial',
                'body' => "Desde la histórica Batalla de La Victoria (1814) hasta las montañas de la Colonia Tovar y el famoso cacao de Chuao en la costa aragüeña: vivimos en uno de los estados más diversos de Venezuela.",
                'cta' => 'Aragua lo tiene todo: valle, montaña, historia y costa',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'NATURALEZA DE ARAGUA · FLORA',
                'title' => 'El Araguaney y el Samán: gigantes de nuestros valles',
                'body' => "Cuando llega el fin de la sequía, las laderas de Aragua se tiñen del amarillo intenso del Araguaney, mientras la sombra de los samanes ha acompañado por siglos a los pueblos del valle.",
                'cta' => 'Naturaleza viva en el Municipio José Félix Ribas, Aragua',
                'image' => $art['zuata_embalse'],
            ],
            [
                'theme' => 'zuata',
                'tag' => 'GEOGRAFÍA DE ZUATA · AGUA Y VIDA',
                'title' => 'De la quebrada de Zuata a la cuenca del Lago de Valencia',
                'body' => "Las aguas de Zuata se conectan con el sistema del río Aragua, alimentando la gran cuenca endorreica del Lago de Valencia y dando vida a cientos de hectáreas agrícolas de nuestra región.",
                'cta' => 'Cuidar nuestras quebradas es cuidar el futuro de Zuata',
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
