@extends('layout')

@section('content')
<div class="geme-panel">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h1 class="h3 mb-0"><i class="bi bi-broadcast text-danger"></i> Sala Webcast (En Vivo + Chat sin clave)</h1>
            <div class="text-muted small">
                Un solo enlace público para mostrar App GEME o dar charlas en vivo con comentarios y preguntas en tiempo real, sin que el visitante necesite registro ni clave.
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center flex-wrap">
            <a href="{{ route('settings.webcast.studio') }}" target="_blank" rel="noopener" class="btn btn-danger">
                <i class="bi bi-camera-video-fill"></i> Abrir Estudio (Cámara + Compartir Navegador)
            </a>
            @if($config['enabled'] && $config['is_live'] && $config['stream_url'] !== '')
                <span class="badge bg-danger fs-6"><i class="bi bi-record-circle"></i> EN VIVO</span>
            @endif
            @if($config['enabled'])
                <span class="badge bg-success fs-6">Sala activa</span>
                <a href="{{ $webcastUrl }}" target="_blank" rel="noopener" class="btn btn-primary">
                    <i class="bi bi-box-arrow-up-right"></i> Abrir Sala Webcast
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
                <label for="wc-public-url" class="form-label fw-semibold small mb-1">Enlace público abierto para invitar por WhatsApp (sin clave ni registro):</label>
                <div class="input-group">
                    <input type="text" id="wc-public-url" class="form-control" value="{{ $webcastUrl }}" readonly>
                    <button type="button" class="btn btn-outline-primary" id="copy-wc-url-btn">
                        <i class="bi bi-clipboard"></i> Copiar enlace
                    </button>
                </div>
                <div class="form-text">
                    Mientras la sala esté desactivada, este enlace devuelve 404. Cuando la actives, cualquier persona con el enlace entra directo a ver y comentar.
                </div>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('settings.webcast.update') }}">
        @csrf

        <div class="row g-3">
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header fw-semibold">1. Estado de la sala y video en vivo</div>
                    <div class="card-body">
                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="wc_enabled" name="enabled" value="1" @checked(old('enabled', $config['enabled']))>
                            <label class="form-check-label fw-semibold" for="wc_enabled">
                                Activar Sala Webcast pública (/webcast)
                            </label>
                            <div class="form-text">Desactivada por defecto en otras tiendas GEME.</div>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="wc_is_live" name="is_live" value="1" @checked(old('is_live', $config['is_live']))>
                            <label class="form-check-label fw-semibold" for="wc_is_live">
                                Transmitiendo EN VIVO ahora
                            </label>
                            <div class="form-text">Si lo apagas mientras la sala sigue activa, los invitados ven la "Sala de espera" y ya pueden ir saludando en el chat.</div>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" role="switch" id="wc_chat_enabled" name="chat_enabled" value="1" @checked(old('chat_enabled', $config['chat_enabled']))>
                            <label class="form-check-label fw-semibold" for="wc_chat_enabled">
                                Permitir comentarios en el chat
                            </label>
                        </div>

                        <div class="mb-2">
                            <label class="form-label small fw-semibold" for="wc_stream_url">URL del video en vivo (HLS .m3u8, WebRTC o MP4)</label>
                            <input type="url" class="form-control" id="wc_stream_url" name="stream_url" value="{{ old('stream_url', $config['stream_url']) }}" maxlength="500" placeholder="https://live.quorixtech.eu/hls/live/evento/index.m3u8">
                            <div class="d-flex flex-wrap gap-1 mt-2">
                                @if($tvLiveUrl !== '')
                                    <button type="button" class="btn btn-outline-secondary btn-sm wc-preset-btn" data-url="{{ $tvLiveUrl }}">
                                        Usar URL de Pantalla TV
                                    </button>
                                @endif
                                <button type="button" class="btn btn-outline-primary btn-sm wc-preset-btn" data-url="https://live.quorixtech.eu/hls/live/evento/index.m3u8">
                                    HLS OBS (evento)
                                </button>
                                <button type="button" class="btn btn-outline-primary btn-sm wc-preset-btn" data-url="https://live.quorixtech.eu/hls/live/index.m3u8">
                                    HLS Cámara (/live)
                                </button>
                                <button type="button" class="btn btn-outline-info btn-sm wc-preset-btn" data-url="https://live.quorixtech.eu/webrtc/live/">
                                    WebRTC (&lt;1 s)
                                </button>
                            </div>
                            <div class="form-text">
                                <strong>Recomendado para Webcast con chat interactivo (iPhone, Android y PC):</strong> <strong>WebRTC (&lt;1 s)</strong> (<code>https://live.quorixtech.eu/webrtc/live/</code>). También funciona con <strong>HLS</strong> (<code>.m3u8</code>) con respaldo automático a WebRTC en iPhone.
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header fw-semibold">2. Textos del evento y botón de WhatsApp</div>
                    <div class="card-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="wc_title">Título del Webcast</label>
                            <input type="text" class="form-control" id="wc_title" name="title" value="{{ old('title', $config['title']) }}" maxlength="120" placeholder="Ej. Demo en Vivo · App GEME para Bodegones y Comercios">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="wc_subtitle">Subtítulo / descripción breve</label>
                            <input type="text" class="form-control" id="wc_subtitle" name="subtitle" value="{{ old('subtitle', $config['subtitle']) }}" maxlength="240">
                        </div>

                        <div class="mb-3">
                            <label class="form-label small fw-semibold" for="wc_welcome">Mensaje de bienvenida arriba del chat</label>
                            <input type="text" class="form-control" id="wc_welcome" name="welcome_message" value="{{ old('welcome_message', $config['welcome_message']) }}" maxlength="300">
                        </div>

                        <div class="row g-2">
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold" for="wc_cta_label">Texto del botón CTA (opcional)</label>
                                <input type="text" class="form-control" id="wc_cta_label" name="cta_label" value="{{ old('cta_label', $config['cta_label']) }}" maxlength="80" placeholder="Quiero mi demo por WhatsApp">
                            </div>
                            <div class="col-md-7">
                                <label class="form-label small fw-semibold" for="wc_cta_url">Enlace del botón (WhatsApp o catálogo)</label>
                                <input type="url" class="form-control" id="wc_cta_url" name="cta_url" value="{{ old('cta_url', $config['cta_url']) }}" maxlength="500" placeholder="https://wa.me/584121234567?text=Quiero%20info%20de%20App%20GEME">
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="mt-3 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-primary btn-lg">
                <i class="bi bi-save"></i> Guardar Sala Webcast
            </button>
            <a href="{{ route('settings.webcast.studio') }}" target="_blank" rel="noopener" class="btn btn-danger btn-lg">
                <i class="bi bi-camera-video-fill"></i> Abrir Estudio (Transmitir Pantalla + Cámara)
            </a>
            @if($config['enabled'])
                <a href="{{ $webcastUrl }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-lg">
                    <i class="bi bi-broadcast"></i> Ver Sala como Invitado
                </a>
            @endif
        </div>
    </form>

    <div class="card mt-4">
        <div class="card-header fw-semibold d-flex flex-wrap justify-content-between align-items-center gap-2">
            <span><i class="bi bi-chat-left-text text-primary"></i> Comentarios recientes y contactos privados ({{ $messages->count() }})</span>
            @if($messages->isNotEmpty())
                <form method="POST" action="{{ route('settings.webcast.messages.clear') }}" onsubmit="return confirm('¿Limpiar todos los comentarios visibles del chat para iniciar un nuevo evento?');">
                    @csrf
                    <button type="submit" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-eraser"></i> Limpiar chat para nuevo evento
                    </button>
                </form>
            @endif
        </div>
        <div class="card-body">
            @if($messages->isEmpty())
                <div class="text-muted small">Todavía no hay comentarios visibles en la sala. Cuando los asistentes comenten en <code>/webcast</code>, aparecerán aquí (y también podrás fijarlos o responder en vivo desde la propia sala).</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th>Asistente</th>
                                <th>Contacto privado</th>
                                <th>Comentario</th>
                                <th>Hora</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($messages as $msg)
                                <tr class="{{ $msg->is_pinned ? 'table-warning' : '' }}">
                                    <td class="fw-semibold">
                                        {{ $msg->author_name }}
                                        @if($msg->is_host)
                                            <span class="badge bg-warning text-dark">Anfitrión</span>
                                        @endif
                                        @if($msg->is_pinned)
                                            <span class="badge bg-info text-dark">Fijado</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted">{{ $msg->author_contact ?: '—' }}</td>
                                    <td class="small">{{ $msg->body }}</td>
                                    <td class="small text-muted text-nowrap">{{ $msg->created_at?->copy()->timezone('America/Caracas')->format('d/m H:i') }}</td>
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="{{ route('settings.webcast.messages.pin', $msg) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-warning btn-sm" title="{{ $msg->is_pinned ? 'Desfijar' : 'Fijar arriba del chat' }}">
                                                <i class="bi bi-pin-angle-fill"></i>
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('settings.webcast.messages.hide', $msg) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-outline-danger btn-sm" title="Ocultar comentario">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <div class="card mt-4">
        <div class="card-header fw-semibold"><i class="bi bi-laptop text-info"></i> Cómo mostrar App GEME + tu cámara a la vez (OBS Studio en 3 minutos)</div>
        <div class="card-body small">
            <ol class="mb-2">
                <li>Descarga gratis <strong>OBS Studio</strong> (<code>obsproject.com</code>) en tu PC o laptop.</li>
                <li>En el recuadro <strong>Fuentes (+)</strong> agrega:
                    <ul>
                        <li><strong>Captura de ventana / pantalla</strong> → selecciona la ventana donde tienes abierto <strong>App GEME</strong> (o tu presentación).</li>
                        <li><strong>Dispositivo de captura de video</strong> → tu cámara web, y arrástrala a la esquina inferior derecha en tamaño pequeño.</li>
                    </ul>
                </li>
                <li>En <strong>Ajustes → Emisión</strong> elige servicio <strong>Personalizado</strong>:
                    <ul>
                        <li><strong>Servidor:</strong> <code>rtmp://live.quorixtech.eu:1935/live</code></li>
                        <li><strong>Clave de transmisión:</strong> <code>evento?user=quorixlive&amp;pass=TU_CLAVE</code></li>
                    </ul>
                </li>
                <li>Pulsa <strong>Iniciar transmisión</strong> en OBS, pega arriba <code>https://live.quorixtech.eu/hls/live/evento/index.m3u8</code>, activa la sala y comparte <code>{{ $webcastUrl }}</code> por WhatsApp.</li>
            </ol>
            <div class="text-muted">
                Tip: si abres <code>{{ $webcastUrl }}</code> desde tu teléfono o una segunda pestaña habiendo iniciado sesión como admin en GEME, podrás leer los comentarios, responder como <strong>Anfitrión</strong> y fijar preguntas en vivo con un toque.
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    document.getElementById('copy-wc-url-btn')?.addEventListener('click', async function () {
        const input = document.getElementById('wc-public-url');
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

    document.querySelectorAll('.wc-preset-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            const input = document.getElementById('wc_stream_url');
            if (input) input.value = this.dataset.url || '';
        });
    });
})();
</script>
@endpush
