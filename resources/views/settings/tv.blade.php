@extends('layout')

@section('content')
<div class="geme-panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0"><i class="bi bi-tv"></i> Pantalla Smart TV (Vitrina dinámica)</h1>
            <div class="text-muted small">
                Convierte cualquier Smart TV o Android TV en una vitrina en bucle auto-actualizable con tus productos, tasa BCV, clima y contenido diario.
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            @if($config['enabled'] && $config['live_enabled'] && $config['live_url'] !== '')
                <span class="badge bg-danger fs-6"><i class="bi bi-record-circle"></i> EN VIVO</span>
            @endif
            @if($config['enabled'])
                <span class="badge bg-success fs-6"><i class="bi bi-broadcast"></i> Activa</span>
                <a href="{{ $tvUrl }}" target="_blank" rel="noopener" class="btn btn-primary">
                    <i class="bi bi-box-arrow-up-right"></i> Abrir Pantalla TV
                </a>
            @else
                <span class="badge bg-secondary fs-6">Desactivada (por defecto)</span>
            @endif
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
        </div>
    @endif

    <div class="card mb-3 border-info">
        <div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="flex-grow-1">
                <label for="tv-public-url" class="form-label fw-semibold small mb-1">Enlace fijo para abrir en tu Smart TV / Android TV:</label>
                <div class="input-group">
                    <input type="text" id="tv-public-url" class="form-control" value="{{ $tvUrl }}" readonly>
                    <button type="button" class="btn btn-outline-primary" id="copy-tv-url-btn">
                        <i class="bi bi-clipboard"></i> Copiar enlace
                    </button>
                </div>
                <div class="form-text">
                    Mientras esté desactivada, este enlace devuelve 404. Al activarla, el televisor se sincroniza automáticamente cada 15 minutos sin usar USB.
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.tv.update') }}">
        @csrf

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header fw-semibold">1. Activación y apariencia en pantalla</div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="tv_enabled" name="enabled" value="1" @checked($config['enabled'])>
                            <label class="form-check-label fw-semibold" for="tv_enabled">
                                Activar Pantalla Smart TV en esta tienda
                            </label>
                            <div class="form-text">Desactivada por defecto en nuevas instalaciones de GEME.</div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="tv_kicker">Nombre / Encabezado superior</label>
                            <input type="text" class="form-control" id="tv_kicker" name="kicker" value="{{ old('kicker', $config['kicker']) }}" maxlength="120" placeholder="Ej. Carolinas · TIENDA TECNOLÓGICA">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="tv_title">Título de portada</label>
                            <input type="text" class="form-control" id="tv_title" name="title" value="{{ old('title', $config['title']) }}" maxlength="120" placeholder="Ej. CATÁLOGO TECNO">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="tv_subtitle">Subtítulo de portada</label>
                            <input type="text" class="form-control" id="tv_subtitle" name="subtitle" value="{{ old('subtitle', $config['subtitle']) }}" maxlength="250">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="tv_footer_cta">Mensaje inferior fijo</label>
                            <input type="text" class="form-control" id="tv_footer_cta" name="footer_cta" value="{{ old('footer_cta', $config['footer_cta']) }}" maxlength="250">
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold" for="tv_mode">Diseño de productos</label>
                                <select class="form-select" id="tv_mode" name="mode">
                                    <option value="3" @selected($config['mode'] === 3)>Vitrina TV (3 productos por pantalla)</option>
                                    <option value="2" @selected($config['mode'] === 2)>Compacto / Celular y tablet (2 productos por pantalla)</option>
                                    <option value="1" @selected($config['mode'] === 1)>Destacado (1 producto por pantalla)</option>
                                </select>
                                <div class="form-text">También puedes abrir en un celular <code>/tv?mode=2</code> o <code>/tv?mode=1</code> sin cambiar el TV.</div>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold" for="tv_seconds">Duración por diapositiva (seg.)</label>
                                <input type="number" class="form-control" id="tv_seconds" name="seconds" min="4" max="30" value="{{ old('seconds', $config['seconds']) }}">
                            </div>
                        </div>

                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="tv_show_prices" name="show_prices" value="1" @checked($config['show_prices'])>
                            <label class="form-check-label" for="tv_show_prices">Mostrar precios en USD</label>
                        </div>
                        <div class="form-check mb-1">
                            <input class="form-check-input" type="checkbox" id="tv_show_bs" name="show_bs" value="1" @checked($config['show_bs'])>
                            <label class="form-check-label" for="tv_show_bs">Mostrar equivalente en Bs. (tasa BCV vigente)</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="tv_show_bcv_bar" name="show_bcv_bar" value="1" @checked($config['show_bcv_bar'])>
                            <label class="form-check-label" for="tv_show_bcv_bar">Mostrar tasa BCV del día en la barra superior</label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header fw-semibold">2. Categorías a mostrar en el televisor</div>
                    <div class="card-body">
                        <p class="small text-muted mb-2">
                            Selecciona las categorías que aparecerán en el bucle (si no marcas ninguna, se mostrarán todas las visibles del catálogo público).
                        </p>

                        <div class="d-flex flex-wrap gap-1 align-items-center mb-2">
                            <input type="text" id="tv-cat-filter" class="form-control form-control-sm" placeholder="Buscar categoría (ej. Tecno, Cables)..." style="max-width: 240px;">
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="tv-cat-all">Todas</button>
                            <button type="button" class="btn btn-outline-secondary btn-sm" id="tv-cat-none">Ninguna</button>
                        </div>

                        @if(!empty($categoryGroups))
                            <div class="d-flex flex-wrap gap-1 align-items-center mb-2">
                                <span class="small text-muted me-1">Grupos:</span>
                                @foreach($categoryGroups as $groupName => $groupIds)
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm py-0 px-2 tv-group-btn"
                                            data-ids="{{ implode(',', $groupIds) }}">
                                        + {{ $groupName }} ({{ count($groupIds) }})
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <div id="tv-cat-list" class="border rounded p-2 bg-white" style="max-height: 290px; overflow-y: auto;">
                            @forelse($categories as $cat)
                                <div class="form-check tv-cat-item" data-name="{{ mb_strtolower($cat->name) }}">
                                    <input class="form-check-input tv-cat-cb"
                                           type="checkbox"
                                           name="category_ids[]"
                                           value="{{ $cat->id }}"
                                           id="tv_cat_{{ $cat->id }}"
                                           data-count="{{ $cat->products_count }}"
                                           @checked(in_array($cat->id, $config['category_ids'], true))>
                                    <label class="form-check-label small d-flex justify-content-between gap-2" for="tv_cat_{{ $cat->id }}">
                                        <span>{{ $cat->name }}</span>
                                        <span class="text-muted">({{ $cat->products_count }})</span>
                                    </label>
                                </div>
                            @empty
                                <div class="small text-muted">No hay categorías activas en catálogo público.</div>
                            @endforelse
                        </div>

                        <div class="small text-muted mt-2" id="tv-cat-summary">
                            Seleccionadas: 0 categorías · 0 productos
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card">
                    <div class="card-header fw-semibold">3. Folios dinámicos sorpresa, temas del día y avisos propios</div>
                    <div class="card-body">
                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="form-check form-switch mb-2">
                                    <input class="form-check-input" type="checkbox" role="switch" id="tv_interludes_enabled" name="interludes_enabled" value="1" @checked($config['interludes_enabled'])>
                                    <label class="form-check-label fw-semibold" for="tv_interludes_enabled">
                                        Intercalar folios sorpresa para mantener la atención
                                    </label>
                                </div>

                                <div class="row g-2 mb-3">
                                    <div class="col-sm-6">
                                        <label class="form-label small fw-semibold" for="tv_every">Mostrar 1 folio cada</label>
                                        <div class="input-group input-group-sm">
                                            <input type="number" class="form-control" id="tv_every" name="interlude_every" min="2" max="20" value="{{ old('interlude_every', $config['interlude_every']) }}">
                                            <span class="input-group-text">diapositivas</span>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <label class="form-label small fw-semibold" for="tv_zone">Naturaleza y cultura local</label>
                                        <select class="form-select form-select-sm" id="tv_zone" name="zone">
                                            <option value="zuata_aragua" @selected($config['zone'] === 'zuata_aragua')>Zuata / La Victoria / Aragua</option>
                                            <option value="venezuela" @selected($config['zone'] === 'venezuela')>Venezuela (general)</option>
                                            <option value="none" @selected($config['zone'] === 'none')>Ninguna</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="small fw-semibold mb-2">Temáticas activas y frecuencia relativa (rotan cada día / noticias cada 2 h):</div>
                                @php
                                    $topicDefs = [
                                        'cyber'     => 'Noticias en vivo · Ciberseguridad (fuentes abiertas, cada 2 h)',
                                        'tech_news' => 'Noticias en vivo · Internet, Redes e IA (fuentes abiertas, cada 2 h)',
                                        'geme'      => 'Miniseries App GEME para comercios + aviso 18 de abril (SENIAT)',
                                        'zone'      => 'Naturaleza y cultura local (Zuata, aves, La Llora, Henri Pittier…)',
                                        'daily'     => 'Tema del día, efemérides y clima en vivo',
                                        'humor'     => 'Pausa para sonreír (humor tecnológico limpio)',
                                        'ia'        => 'Curiosidades de IA y tecnología',
                                    ];
                                    $weights = $config['topic_weights'] ?? \App\Services\TvDisplayService::DEFAULT_TOPIC_WEIGHTS;
                                @endphp
                                <div class="d-flex flex-column gap-2 mb-3">
                                    @foreach($topicDefs as $tpKey => $tpLabel)
                                        @php
                                            $tpChecked = in_array($tpKey, $config['topics'], true);
                                            $tpWeight = (int) old('topic_weights.' . $tpKey, $weights[$tpKey] ?? 1);
                                        @endphp
                                        <div class="d-flex justify-content-between align-items-center gap-2 border rounded px-2 py-1 bg-light">
                                            <div class="form-check mb-0">
                                                <input class="form-check-input tv-topic-cb" type="checkbox" name="topics[]" value="{{ $tpKey }}" id="tp_{{ $tpKey }}" data-weight-select="tw_{{ $tpKey }}" @checked($tpChecked)>
                                                <label class="form-check-label small" for="tp_{{ $tpKey }}">{{ $tpLabel }}</label>
                                            </div>
                                            <select class="form-select form-select-sm" style="width: 145px; flex-shrink: 0;" name="topic_weights[{{ $tpKey }}]" id="tw_{{ $tpKey }}" @disabled(!$tpChecked)>
                                                <option value="1" @selected($tpWeight === 1)>Normal (1×)</option>
                                                <option value="2" @selected($tpWeight === 2)>Frecuente (2×)</option>
                                                <option value="3" @selected($tpWeight === 3)>Alta (3×)</option>
                                                <option value="4" @selected($tpWeight === 4)>Prioritaria (4×)</option>
                                            </select>
                                        </div>
                                    @endforeach
                                </div>

                                <div class="border rounded p-2 mb-2 bg-light">
                                    <div class="small fw-semibold mb-1"><i class="bi bi-rss text-warning"></i> Fuentes abiertas fiables en español (RSS/Atom, actualizadas cada 2 h):</div>
                                    <div class="row g-1">
                                        @foreach($newsCatalog as $srcKey => $srcMeta)
                                            <div class="col-sm-6">
                                                <div class="form-check mb-0">
                                                    <input class="form-check-input" type="checkbox" name="news_sources[]" value="{{ $srcKey }}" id="ns_{{ $srcKey }}" @checked(in_array($srcKey, $config['news_sources'] ?? [], true))>
                                                    <label class="form-check-label small" for="ns_{{ $srcKey }}">
                                                        {{ $srcMeta['name'] }}
                                                        <span class="text-muted">({{ $srcMeta['topic'] === 'cyber' ? 'Ciber' : 'Internet/Tech' }})</span>
                                                    </label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <div class="form-check mt-2 pt-1 border-top">
                                        <input class="form-check-input" type="checkbox" name="refresh_news_now" value="1" id="refresh_news_now">
                                        <label class="form-check-label small text-primary fw-semibold" for="refresh_news_now">Forzar descarga fresca de titulares al guardar</label>
                                    </div>
                                </div>

                                <div class="form-check border-top pt-2">
                                    <input class="form-check-input" type="checkbox" name="weather_enabled" value="1" id="tv_weather" @checked($config['weather_enabled'])>
                                    <label class="form-check-label small" for="tv_weather">Mostrar temperatura actual en vivo (Open-Meteo, gratuito)</label>
                                </div>
                            </div>

                            <div class="col-lg-6">
                                <label class="form-label small fw-semibold" for="tv_custom_notices">
                                    Avisos u ofertas personalizadas del día (opcional, 1 por línea)
                                </label>
                                <textarea class="form-control" id="tv_custom_notices" name="custom_notices_text" rows="7" placeholder="Ej.&#10;Promo de hoy | 10% menos en audífonos inalámbricos pagando en divisas&#10;Horario especial | Hoy atendemos hasta las 7:00 PM">{{ old('custom_notices_text', implode("\n", $config['custom_notices'])) }}</textarea>
                                <div class="form-text">
                                    Usa el formato <code>Título | Mensaje</code> (o escribe solo el mensaje). Al guardar, el televisor los mostrará automáticamente en el siguiente ciclo.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-12">
                <div class="card {{ $config['live_enabled'] ? 'border-danger' : '' }}">
                    <div class="card-header fw-semibold d-flex justify-content-between align-items-center">
                        <span><i class="bi bi-camera-video text-danger"></i> 4. Modo En Vivo (Esports, Charlas de Ciberseguridad, Streaming propio sin YouTube/Twitch)</span>
                        @if($config['live_enabled'] && $config['live_url'] !== '')
                            <span class="badge bg-danger">TRANSMITIENDO EN TV</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="tv_live_enabled" name="live_enabled" value="1" @checked(old('live_enabled', $config['live_enabled']))>
                            <label class="form-check-label fw-semibold" for="tv_live_enabled">
                                Activar Modo En Vivo ahora (el televisor cambia solo en ~30 segundos; al apagarlo vuelve al catálogo)
                            </label>
                        </div>

                        <div class="row g-3">
                            <div class="col-lg-6">
                                <label class="form-label small fw-semibold" for="tv_live_url">URL de la transmisión (HLS .m3u8, WebRTC, MP4 o embed)</label>
                                <input type="url" class="form-control" id="tv_live_url" name="live_url" value="{{ old('live_url', $config['live_url']) }}" maxlength="500" placeholder="https://live.quorixtech.eu/hls/live/index.m3u8">
                                <div class="form-text">
                                    Soporta streams propios de <strong>MediaMTX / Owncast</strong> (<code>.m3u8</code> o <code>/webrtc/live/</code>), videos <code>.mp4</code> grabados o enlaces embebidos.
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label small fw-semibold" for="tv_live_title">Título del evento en pantalla</label>
                                <input type="text" class="form-control" id="tv_live_title" name="live_title" value="{{ old('live_title', $config['live_title']) }}" maxlength="120" placeholder="Ej. Torneo Esports Zuata · Final / Charla de Ciberseguridad">
                            </div>
                            <div class="col-lg-6">
                                <label class="form-label small fw-semibold" for="tv_live_subtitle">Cintillo / subtítulo inferior del evento (opcional)</label>
                                <input type="text" class="form-control" id="tv_live_subtitle" name="live_subtitle" value="{{ old('live_subtitle', $config['live_subtitle']) }}" maxlength="220" placeholder="Ej. Transmisión directa desde Zuata, Aragua — Consulta nuestros productos gaming">
                            </div>
                            <div class="col-lg-3">
                                <label class="form-label small fw-semibold" for="tv_live_layout">Diseño en el televisor</label>
                                <select class="form-select" id="tv_live_layout" name="live_layout">
                                    <option value="lbar" @selected(old('live_layout', $config['live_layout']) === 'lbar')>TV Comercial (75% en vivo + productos al lado)</option>
                                    <option value="fullscreen" @selected(old('live_layout', $config['live_layout']) === 'fullscreen')>Pantalla completa + cintillo EN VIVO</option>
                                </select>
                            </div>
                            <div class="col-lg-3 d-flex align-items-end">
                                <div class="form-check mb-2">
                                    <input class="form-check-input" type="checkbox" id="tv_live_muted" name="live_muted" value="1" @checked(old('live_muted', $config['live_muted']))>
                                    <label class="form-check-label small" for="tv_live_muted">Iniciar en silencio (asegura autoplay en Android TV)</label>
                                </div>
                            </div>
                        </div>

                        <details class="small text-muted mt-3">
                            <summary class="fw-semibold" style="cursor:pointer;">Cómo transmitir sin YouTube ni Twitch (con tu servidor MediaMTX propio)</summary>
                            <ul class="mt-2 mb-0">
                                <li><strong>Desde PC (OBS Studio — ideal para Esports o charla con diapositivas):</strong> Servidor <code>rtmp://live.quorixtech.eu:1935/live</code>, clave <code>evento?user=TU_USUARIO&amp;pass=TU_CLAVE</code> → pega aquí <code>https://live.quorixtech.eu/hls/live/evento/index.m3u8</code>.</li>
                                <li><strong>Desde el navegador de tu celular o laptop (sin instalar OBS):</strong> abre <code>https://live.quorixtech.eu/webrtc/live/publish</code>, inicia sesión y publica tu cámara → pega aquí <code>https://live.quorixtech.eu/hls/live/index.m3u8</code> (o <code>https://live.quorixtech.eu/webrtc/live/</code> para latencia &lt; 1 s).</li>
                                <li><strong>¿Quieres permitir comentarios/chat en vivo?</strong> Abre la <a href="{{ route('settings.webcast.edit') }}" class="fw-semibold">Sala Webcast (/settings/webcast)</a> para compartir un enlace abierto sin clave con video + chat en tiempo real.</li>
                            </ul>
                        </details>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-3 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="bi bi-save"></i> Guardar configuración
            </button>
            @if($config['enabled'])
                <a href="{{ $tvUrl }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-lg">
                    <i class="bi bi-tv"></i> Ver vista previa en Pantalla TV
                </a>
            @endif
        </div>
    </form>

    <div class="card mt-4">
        <div class="card-header fw-semibold"><i class="bi bi-android2 text-success"></i> Cómo ponerlo en tu Android TV (ej. Westinghouse 32") sin usar USB</div>
        <div class="card-body small">
            <div class="row g-3">
                <div class="col-md-6">
                    <h6 class="fw-bold">Opción rápida (navegador del televisor)</h6>
                    <ol class="mb-0">
                        <li>Conecta tu televisor Android al Wi-Fi de la tienda.</li>
                        <li>Abre el navegador que ya trae (o instala gratis <strong>TV Bro</strong> / <strong>BrowseHere</strong> desde Google Play Store).</li>
                        <li>Entra a <code>{{ $tvUrl }}</code>, guárdalo en <strong>Favoritos / Página de inicio</strong> y pulsa el botón <strong>⛶ TV</strong> (pantalla completa).</li>
                        <li>¡Listo! Se actualiza sola cada 15 minutos con nuevos productos, precios, tasa BCV y temas del día.</li>
                    </ol>
                </div>
                <div class="col-md-6">
                    <h6 class="fw-bold">Opción 100% automática al encender el TV (Modo Kiosko)</h6>
                    <ol class="mb-0">
                        <li>Instala <strong>Fully Kiosk Browser</strong> (o configura <strong>TV Bro</strong> como inicio) en tu Android TV.</li>
                        <li>En <em>Start URL</em> escribe <code>{{ $tvUrl }}</code> y activa <em>Keep Screen On</em> + <em>Launch on Boot</em>.</li>
                        <li>Cada mañana solo enciendes el televisor: abre directo en pantalla completa, no se suspende y si se cae el Wi-Fi sigue rodando en caché.</li>
                    </ol>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const filterInput = document.getElementById('tv-cat-filter');
    const cbs = Array.from(document.querySelectorAll('.tv-cat-cb'));
    const summaryEl = document.getElementById('tv-cat-summary');

    function updateSummary() {
        if (!summaryEl) return;
        let cats = 0, prods = 0;
        cbs.forEach(cb => {
            if (cb.checked) {
                cats++;
                prods += parseInt(cb.dataset.count || '0', 10);
            }
        });
        summaryEl.textContent = cats === 0
            ? 'Sin filtro específico: se mostrarán todas las categorías visibles del catálogo público.'
            : `Seleccionadas: ${cats} categoría${cats === 1 ? '' : 's'} · ${prods} producto${prods === 1 ? '' : 's'}`;
    }

    cbs.forEach(cb => cb.addEventListener('change', updateSummary));

    filterInput?.addEventListener('input', function () {
        const term = this.value.trim().toLowerCase();
        document.querySelectorAll('#tv-cat-list .tv-cat-item').forEach(item => {
            item.classList.toggle('d-none', term !== '' && !(item.dataset.name || '').includes(term));
        });
    });

    document.getElementById('tv-cat-all')?.addEventListener('click', () => {
        document.querySelectorAll('#tv-cat-list .tv-cat-item:not(.d-none) .tv-cat-cb').forEach(cb => cb.checked = true);
        updateSummary();
    });

    document.getElementById('tv-cat-none')?.addEventListener('click', () => {
        document.querySelectorAll('#tv-cat-list .tv-cat-item:not(.d-none) .tv-cat-cb').forEach(cb => cb.checked = false);
        updateSummary();
    });

    document.querySelectorAll('.tv-group-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const ids = new Set((this.dataset.ids || '').split(',').filter(Boolean));
            cbs.forEach(cb => { if (ids.has(cb.value)) cb.checked = true; });
            updateSummary();
        });
    });

    document.getElementById('copy-tv-url-btn')?.addEventListener('click', async function () {
        const input = document.getElementById('tv-public-url');
        if (!input) return;
        try {
            await navigator.clipboard.writeText(input.value);
            this.innerHTML = '<i class="bi bi-check2"></i> Copiado';
            setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard"></i> Copiar enlace'; }, 2000);
        } catch (_) {
            input.select();
            document.execCommand('copy');
        }
    });

    document.querySelectorAll('.tv-topic-cb').forEach(cb => {
        cb.addEventListener('change', function () {
            const sel = document.getElementById(this.dataset.weightSelect);
            if (sel) sel.disabled = !this.checked;
        });
    });

    updateSummary();
})();
</script>
@endpush
