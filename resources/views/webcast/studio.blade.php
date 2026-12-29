<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Estudio Webcast · {{ $config['business_name'] }}</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        :root {
            --bg: #070e1a;
            --panel: #0f1b2e;
            --panel-2: #162640;
            --border: rgba(148, 163, 184, 0.2);
            --text: #f1f5f9;
            --muted: #94a3b8;
            --accent: #38bdf8;
            --danger: #ef4444;
            --green: #22c55e;
            --gold: #f59e0b;
        }
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            background: var(--bg);
            color: var(--text);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            min-height: 100vh;
        }
        .st-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 10px 16px;
            background: rgba(15, 27, 46, 0.96);
            border-bottom: 1px solid var(--border);
            flex-wrap: wrap;
        }
        .st-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            font-weight: 700;
            font-size: 15px;
        }
        .st-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
        }
        .st-badge-idle { background: rgba(148, 163, 184, 0.16); color: #cbd5e1; border: 1px solid var(--border); }
        .st-badge-live { background: rgba(239, 68, 68, 0.2); color: #fca5a5; border: 1px solid rgba(239, 68, 68, 0.55); }
        .st-badge-viewers { background: rgba(56, 189, 248, 0.15); color: #bae6fd; border: 1px solid rgba(56, 189, 248, 0.35); }
        .st-dot { width: 8px; height: 8px; border-radius: 50%; background: var(--danger); box-shadow: 0 0 8px var(--danger); }
        .st-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; }

        .st-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 12px;
            border-radius: 8px;
            border: 1px solid var(--border);
            background: var(--panel-2);
            color: var(--text);
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            cursor: pointer;
            transition: background 0.15s, border-color 0.15s;
        }
        .st-btn:hover { background: #1e3558; border-color: rgba(148, 163, 184, 0.45); }
        .st-btn.active { background: #0284c7; border-color: #38bdf8; color: #fff; }
        .st-btn-live { background: #dc2626; border-color: #f87171; color: #fff; font-weight: 700; }
        .st-btn-live:hover { background: #ef4444; }
        .st-btn-stop { background: #334155; border-color: #94a3b8; color: #fff; font-weight: 700; }
        .st-btn-green { background: #15803d; border-color: #4ade80; color: #fff; }
        .st-btn:disabled { opacity: 0.5; cursor: not-allowed; }

        .st-main {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 360px;
            height: calc(100vh - 54px);
        }
        .st-stage-col {
            display: flex;
            flex-direction: column;
            gap: 10px;
            padding: 10px 14px 16px;
            overflow-y: auto;
            min-width: 0;
        }
        .st-warn {
            background: rgba(245, 158, 11, 0.14);
            border: 1px solid rgba(245, 158, 11, 0.45);
            color: #fde68a;
            border-radius: 10px;
            padding: 10px 14px;
            font-size: 13px;
        }
        .st-warn a { color: #fff; font-weight: 700; }

        .st-canvas-wrap {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 9;
            background: #020617;
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid var(--border);
            box-shadow: 0 18px 42px rgba(0, 0, 0, 0.45);
            flex-shrink: 0;
        }
        .st-canvas-wrap:fullscreen {
            border-radius: 0;
            border: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #000;
        }
        .st-canvas-wrap canvas {
            width: 100%;
            height: 100%;
            display: block;
            object-fit: contain;
        }
        .st-fs-btn {
            position: absolute;
            top: 12px;
            right: 12px;
            z-index: 8;
            background: rgba(15, 23, 42, 0.82);
            color: #fff;
            border: 1px solid rgba(148, 163, 184, 0.45);
            border-radius: 8px;
            padding: 6px 10px;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .st-fs-btn:hover { background: rgba(2, 132, 199, 0.9); border-color: #38bdf8; }
        .st-live-overlay {
            position: absolute;
            top: 12px;
            left: 12px;
            display: none;
            align-items: center;
            gap: 8px;
            background: rgba(220, 38, 38, 0.9);
            color: #fff;
            padding: 5px 11px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 800;
            letter-spacing: 0.04em;
        }
        .st-live-overlay.show { display: inline-flex; }

        .st-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }
        .st-toolbar {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            align-items: center;
        }
        .st-divider {
            width: 1px;
            height: 24px;
            background: var(--border);
            margin: 0 2px;
        }
        .st-grid-form {
            display: grid;
            grid-template-columns: minmax(220px, 1.4fr) minmax(120px, 0.7fr) minmax(130px, 0.8fr) auto;
            gap: 8px;
            align-items: end;
        }
        .st-field label {
            display: block;
            font-size: 11px;
            color: var(--muted);
            margin-bottom: 4px;
            font-weight: 600;
        }
        .st-input {
            width: 100%;
            background: #091324;
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 7px 10px;
            font-size: 13px;
            outline: none;
        }
        .st-input:focus { border-color: var(--accent); }
        .st-status-line {
            font-size: 12.5px;
            color: var(--muted);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            flex-wrap: wrap;
        }
        .st-status-line.ok { color: #86efac; }
        .st-status-line.err { color: #fca5a5; }

        .st-chat-col {
            display: flex;
            flex-direction: column;
            background: var(--panel);
            border-left: 1px solid var(--border);
            height: 100%;
            min-height: 0;
        }
        .st-chat-head {
            padding: 11px 14px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            font-size: 14px;
            font-weight: 700;
        }
        .st-chat-feed {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            gap: 8px;
            min-height: 0;
        }
        .st-msg {
            background: var(--panel-2);
            border: 1px solid var(--border);
            border-radius: 9px;
            padding: 8px 10px;
            font-size: 13px;
            line-height: 1.38;
            word-break: break-word;
        }
        .st-msg.is-host { background: rgba(245, 158, 11, 0.12); border-color: rgba(245, 158, 11, 0.42); }
        .st-msg-top { display: flex; justify-content: space-between; align-items: center; gap: 6px; margin-bottom: 3px; }
        .st-msg-name { font-weight: 700; font-size: 12.5px; color: #bae6fd; }
        .st-msg.is-host .st-msg-name { color: #fde68a; }
        .st-mod-btn {
            background: transparent;
            border: 0;
            color: var(--muted);
            cursor: pointer;
            padding: 2px 4px;
            border-radius: 4px;
            font-size: 12px;
        }
        .st-mod-btn:hover { background: rgba(255,255,255,0.08); color: #fff; }
        .st-mod-btn.active { color: #fbbf24; }
        .st-chat-form {
            border-top: 1px solid var(--border);
            padding: 10px 12px;
            display: flex;
            gap: 6px;
            background: rgba(7, 14, 26, 0.65);
        }

        @media (max-width: 1024px) {
            .st-main { grid-template-columns: 1fr; height: auto; }
            .st-grid-form { grid-template-columns: 1fr; }
            .st-chat-col { border-left: 0; border-top: 1px solid var(--border); height: 55vh; min-height: 340px; }
        }
    </style>
</head>
<body>
    <header class="st-topbar">
        <div class="st-brand">
            <i class="bi bi-camera-video-fill" style="color: var(--accent);"></i>
            <span>Estudio Webcast · {{ $config['business_name'] }}</span>
            <span id="st-badge" class="st-badge st-badge-idle">LISTO PARA EMITIR</span>
            <span class="st-badge st-badge-viewers" title="Asistentes viendo /webcast">
                <i class="bi bi-people-fill"></i> <span id="st-viewers">{{ $initialState['viewers'] ?? 0 }}</span>
            </span>
        </div>
        <div class="st-actions">
            <button type="button" class="st-btn" id="st-copy-guest-btn">
                <i class="bi bi-clipboard"></i> Copiar enlace invitados (/webcast)
            </button>
            <a href="{{ $webcastUrl }}" target="_blank" rel="noopener" class="st-btn">
                <i class="bi bi-box-arrow-up-right"></i> Ver como invitado
            </a>
            <a href="{{ $settingsUrl }}" class="st-btn">
                <i class="bi bi-sliders"></i> Ajustes
            </a>
        </div>
    </header>

    <main class="st-main">
        <section class="st-stage-col">
            @if(!$config['enabled'] || !$config['is_live'])
                <div class="st-warn">
                    <i class="bi bi-exclamation-triangle-fill"></i>
                    Tu sala pública <code>/webcast</code> está actualmente <strong>{{ !$config['enabled'] ? 'desactivada' : 'en Sala de Espera' }}</strong>.
                    Actívala en <a href="{{ $settingsUrl }}">Ajustes de Webcast</a> cuando quieras que los invitados vean la transmisión.
                </div>
            @endif

            <div class="st-canvas-wrap" id="st-canvas-wrap">
                <canvas id="studio-canvas" width="1280" height="720"></canvas>
                <div class="st-live-overlay" id="st-live-overlay">
                    <span class="st-dot"></span>
                    <span>EN VIVO</span>
                    <span id="st-timer">00:00</span>
                </div>
                <button type="button" class="st-fs-btn" id="btn-fullscreen" title="Ver vista previa en pantalla completa">
                    <i class="bi bi-arrows-fullscreen"></i> Pantalla completa
                </button>
            </div>

            <div class="st-card">
                <div class="st-toolbar">
                    <button type="button" class="st-btn" id="btn-share-screen">
                        <i class="bi bi-display"></i> Compartir Navegador / Pantalla
                    </button>
                    <button type="button" class="st-btn" id="btn-camera">
                        <i class="bi bi-camera-video"></i> Activar Cámara + Mic
                    </button>
                    <button type="button" class="st-btn" id="btn-mute-mic" disabled>
                        <i class="bi bi-mic-fill"></i> Mic activo
                    </button>

                    <span class="st-divider"></span>

                    <button type="button" class="st-btn active" data-layout="pip">
                        <i class="bi bi-pip"></i> Pantalla + Cámara
                    </button>
                    <button type="button" class="st-btn" data-layout="screen">
                        <i class="bi bi-window-fullscreen"></i> Solo Pantalla
                    </button>
                    <button type="button" class="st-btn" data-layout="cam">
                        <i class="bi bi-person-video"></i> Solo Cámara
                    </button>
                    <button type="button" class="st-btn" id="btn-pip-pos" title="Cambiar esquina de la cámara">
                        <i class="bi bi-arrows-move"></i> Mover Cámara
                    </button>
                    <button type="button" class="st-btn" id="btn-pip-size" title="Cambiar tamaño del recuadro de cámara">
                        <i class="bi bi-aspect-ratio"></i> Cámara: M
                    </button>

                    <span class="st-divider"></span>

                    <button type="button" class="st-btn active" id="btn-screen-fit" title="Alternar entre Llenar 16:9 (sin bordes negros) y Ajustar completa">
                        <i class="bi bi-arrows-angle-expand"></i> Llenar 16:9
                    </button>
                    <label style="display:inline-flex; align-items:center; gap:6px; font-size:12px; color:var(--muted); margin:0;">
                        <i class="bi bi-zoom-in"></i>
                        <input type="range" id="screen-zoom" min="100" max="160" step="5" value="100" style="width:90px; accent-color:var(--accent);">
                        <span id="screen-zoom-label" style="min-width:36px; color:var(--text); font-weight:700;">100%</span>
                    </label>
                </div>

                <div class="st-grid-form">
                    <div class="st-field">
                        <label for="st-whip-url">Destino de emisión (WHIP en live.quorixtech.eu)</label>
                        <input type="url" id="st-whip-url" class="st-input" value="{{ $defaultWhipUrl }}">
                    </div>
                    <div class="st-field">
                        <label for="st-user">Usuario</label>
                        <input type="text" id="st-user" class="st-input" value="quorixlive" autocomplete="username">
                    </div>
                    <div class="st-field">
                        <label for="st-pass">Clave de emisión</label>
                        <input type="password" id="st-pass" class="st-input" placeholder="Tu LIVE_PUBLISH_PASS" autocomplete="current-password">
                    </div>
                    <div>
                        <button type="button" class="st-btn st-btn-live" id="btn-go-live" style="height:35px; padding: 0 16px;">
                            <i class="bi bi-record-circle-fill"></i> Salir en Vivo
                        </button>
                    </div>
                </div>

                <div class="st-status-line" id="st-status">
                    <span>Paso 1: pulsa <strong>Compartir Navegador / Pantalla</strong> (elige tu pestaña de App GEME) y/o <strong>Activar Cámara + Mic</strong>. Paso 2: pon tu clave y pulsa <strong>Salir en Vivo</strong>.</span>
                </div>
            </div>
        </section>

        <aside class="st-chat-col">
            <div class="st-chat-head">
                <span><i class="bi bi-chat-dots-fill" style="color: var(--accent);"></i> Chat en vivo (Anfitrión)</span>
                <span style="font-size:11px; color:var(--muted);">Actualiza cada 3 s</span>
            </div>

            <div class="st-chat-feed" id="st-chat-feed">
                <div style="font-size:12.5px; color:var(--muted);">Aquí verás en tiempo real los comentarios y preguntas que escriban tus invitados en <code>/webcast</code>.</div>
            </div>

            <form class="st-chat-form" id="st-chat-form" autocomplete="off">
                <input type="text" id="st-host-msg" class="st-input" maxlength="500" placeholder="Responder como Anfitrión...">
                <button type="submit" class="st-btn active"><i class="bi bi-send-fill"></i></button>
            </form>
        </aside>
    </main>

    <script>
    (function () {
        const WEBCAST_URL = @json($webcastUrl);
        const STATE_URL = @json($stateUrl);
        const POST_URL = @json($postUrl);
        const HOST_NAME = @json($hostDisplayName);
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');

        const canvas = document.getElementById('studio-canvas');
        const canvasWrap = document.getElementById('st-canvas-wrap');
        const ctx = canvas.getContext('2d');
        ctx.imageSmoothingEnabled = true;
        ctx.imageSmoothingQuality = 'high';

        const btnScreen = document.getElementById('btn-share-screen');
        const btnCamera = document.getElementById('btn-camera');
        const btnMuteMic = document.getElementById('btn-mute-mic');
        const btnPipPos = document.getElementById('btn-pip-pos');
        const btnPipSize = document.getElementById('btn-pip-size');
        const btnScreenFit = document.getElementById('btn-screen-fit');
        const btnFullscreen = document.getElementById('btn-fullscreen');
        const zoomSlider = document.getElementById('screen-zoom');
        const zoomLabel = document.getElementById('screen-zoom-label');
        const btnGoLive = document.getElementById('btn-go-live');
        const whipInput = document.getElementById('st-whip-url');
        const userInput = document.getElementById('st-user');
        const passInput = document.getElementById('st-pass');
        const statusEl = document.getElementById('st-status');
        const badgeEl = document.getElementById('st-badge');
        const liveOverlay = document.getElementById('st-live-overlay');
        const timerEl = document.getElementById('st-timer');
        const viewersEl = document.getElementById('st-viewers');
        const chatFeed = document.getElementById('st-chat-feed');
        const chatForm = document.getElementById('st-chat-form');
        const hostMsgInput = document.getElementById('st-host-msg');
        const copyGuestBtn = document.getElementById('st-copy-guest-btn');

        // Restore username (localStorage) and session password (sessionStorage only)
        try {
            const savedUser = localStorage.getItem('geme_live_user');
            if (savedUser) userInput.value = savedUser;
            const savedPass = sessionStorage.getItem('geme_live_pass');
            if (savedPass) passInput.value = savedPass;
        } catch (_) {}

        copyGuestBtn.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(WEBCAST_URL);
                this.innerHTML = '<i class="bi bi-check2"></i> Enlace copiado';
                setTimeout(() => { this.innerHTML = '<i class="bi bi-clipboard"></i> Copiar enlace invitados (/webcast)'; }, 2000);
            } catch (_) {
                prompt('Copia este enlace:', WEBCAST_URL);
            }
        });

        let screenStream = null;
        let camStream = null;
        let screenVideo = null;
        let camVideo = null;
        let layoutMode = 'pip'; // 'pip' | 'screen' | 'cam'
        const pipCorners = ['br', 'bl', 'tr'];
        let pipCornerIdx = 0;
        const pipSizes = [
            { label: 'S', w: 220, h: 132 },
            { label: 'M', w: 290, h: 174 },
            { label: 'L', w: 380, h: 228 },
        ];
        let pipSizeIdx = 1;
        let screenFitMode = 'cover'; // 'cover' fills 16:9 with zero black bars; 'contain' shows entire frame
        let screenZoom = 1.0;
        let micMuted = false;

        // Audio mixer so mic + tab audio both go into the WebRTC stream cleanly
        let audioCtx = null;
        let audioDest = null;
        let micSourceNode = null;
        let screenAudioSourceNode = null;
        let micGainNode = null;

        function ensureAudioMixer() {
            if (!audioCtx) {
                const AC = window.AudioContext || window.webkitAudioContext;
                audioCtx = new AC();
                audioDest = audioCtx.createMediaStreamDestination();
                // Silent oscillator keeps audio track alive even before mic is turned on
                const osc = audioCtx.createOscillator();
                const silentGain = audioCtx.createGain();
                silentGain.gain.value = 0.00001;
                osc.connect(silentGain);
                silentGain.connect(audioDest);
                osc.start();
            }
            if (audioCtx.state === 'suspended') {
                audioCtx.resume().catch(() => {});
            }
        }

        function attachAudioSources() {
            ensureAudioMixer();
            if (micSourceNode) { try { micSourceNode.disconnect(); } catch (_) {} micSourceNode = null; }
            if (screenAudioSourceNode) { try { screenAudioSourceNode.disconnect(); } catch (_) {} screenAudioSourceNode = null; }

            if (camStream && camStream.getAudioTracks().length > 0) {
                micSourceNode = audioCtx.createMediaStreamSource(new MediaStream([camStream.getAudioTracks()[0]]));
                micGainNode = audioCtx.createGain();
                micGainNode.gain.value = micMuted ? 0 : 1;
                micSourceNode.connect(micGainNode);
                micGainNode.connect(audioDest);
            }
            if (screenStream && screenStream.getAudioTracks().length > 0) {
                screenAudioSourceNode = audioCtx.createMediaStreamSource(new MediaStream([screenStream.getAudioTracks()[0]]));
                screenAudioSourceNode.connect(audioDest);
            }
        }

        function makeHiddenVideo(stream) {
            const v = document.createElement('video');
            v.srcObject = stream;
            v.muted = true;
            v.playsInline = true;
            v.play().catch(() => {});
            return v;
        }

        function setStatus(text, kind) {
            statusEl.className = 'st-status-line' + (kind ? ' ' + kind : '');
            statusEl.textContent = text;
        }

        // Layout switcher
        document.querySelectorAll('[data-layout]').forEach((btn) => {
            btn.addEventListener('click', function () {
                layoutMode = this.dataset.layout;
                document.querySelectorAll('[data-layout]').forEach((b) => b.classList.toggle('active', b === this));
            });
        });

        btnPipPos.addEventListener('click', function () {
            pipCornerIdx = (pipCornerIdx + 1) % pipCorners.length;
        });

        btnPipSize.addEventListener('click', function () {
            pipSizeIdx = (pipSizeIdx + 1) % pipSizes.length;
            this.innerHTML = `<i class="bi bi-aspect-ratio"></i> Cámara: ${pipSizes[pipSizeIdx].label}`;
        });

        btnScreenFit.addEventListener('click', function () {
            screenFitMode = screenFitMode === 'cover' ? 'contain' : 'cover';
            this.classList.toggle('active', screenFitMode === 'cover');
            this.innerHTML = screenFitMode === 'cover'
                ? '<i class="bi bi-arrows-angle-expand"></i> Llenar 16:9'
                : '<i class="bi bi-arrows-angle-contract"></i> Ajustar completa';
        });

        zoomSlider.addEventListener('input', function () {
            const pct = Number(this.value) || 100;
            screenZoom = pct / 100;
            zoomLabel.textContent = pct + '%';
        });

        btnFullscreen.addEventListener('click', function () {
            if (!document.fullscreenElement) {
                (canvasWrap.requestFullscreen || canvasWrap.webkitRequestFullscreen)?.call(canvasWrap);
            } else {
                document.exitFullscreen?.();
            }
        });

        document.addEventListener('fullscreenchange', function () {
            const isFs = !!document.fullscreenElement;
            btnFullscreen.innerHTML = isFs
                ? '<i class="bi bi-fullscreen-exit"></i> Salir pantalla completa'
                : '<i class="bi bi-arrows-fullscreen"></i> Pantalla completa';
        });

        btnMuteMic.addEventListener('click', function () {
            micMuted = !micMuted;
            if (micGainNode) micGainNode.gain.value = micMuted ? 0 : 1;
            this.classList.toggle('active', micMuted);
            this.innerHTML = micMuted
                ? '<i class="bi bi-mic-mute-fill"></i> Mic silenciado'
                : '<i class="bi bi-mic-fill"></i> Mic activo';
        });

        btnScreen.addEventListener('click', async function () {
            if (screenStream) {
                screenStream.getTracks().forEach((t) => t.stop());
                screenStream = null;
                screenVideo = null;
                btnScreen.classList.remove('active');
                btnScreen.innerHTML = '<i class="bi bi-display"></i> Compartir Navegador / Pantalla';
                attachAudioSources();
                return;
            }
            try {
                screenStream = await navigator.mediaDevices.getDisplayMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } },
                    audio: true,
                });
                screenVideo = makeHiddenVideo(screenStream);
                btnScreen.classList.add('active');
                btnScreen.innerHTML = '<i class="bi bi-display-fill"></i> Dejar de compartir pantalla';
                attachAudioSources();
                setStatus('Pantalla/Navegador capturado. Ya puedes salir en vivo o activar también tu cámara.', 'ok');

                screenStream.getVideoTracks()[0].addEventListener('ended', () => {
                    screenStream = null;
                    screenVideo = null;
                    btnScreen.classList.remove('active');
                    btnScreen.innerHTML = '<i class="bi bi-display"></i> Compartir Navegador / Pantalla';
                    attachAudioSources();
                });
            } catch (err) {
                setStatus('No se compartió la pantalla (cancelado o permiso denegado).', 'err');
            }
        });

        btnCamera.addEventListener('click', async function () {
            if (camStream) {
                camStream.getTracks().forEach((t) => t.stop());
                camStream = null;
                camVideo = null;
                btnCamera.classList.remove('active');
                btnCamera.innerHTML = '<i class="bi bi-camera-video"></i> Activar Cámara + Mic';
                btnMuteMic.disabled = true;
                attachAudioSources();
                return;
            }
            try {
                camStream = await navigator.mediaDevices.getUserMedia({
                    video: { width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } },
                    audio: { echoCancellation: true, noiseSuppression: true },
                });
                camVideo = makeHiddenVideo(camStream);
                btnCamera.classList.add('active');
                btnCamera.innerHTML = '<i class="bi bi-camera-video-fill"></i> Apagar Cámara + Mic';
                btnMuteMic.disabled = false;
                attachAudioSources();
                setStatus('Cámara y micrófono listos. Pulsa "Compartir Navegador / Pantalla" para mostrar App GEME.', 'ok');
            } catch (err) {
                setStatus('No se pudo acceder a tu cámara/micrófono: ' + (err.message || err), 'err');
            }
        });

        // Draw helper: supports contain/cover + zoom so shared App GEME fills 16:9 crisply
        function drawVideoScaled(video, x, y, w, h, mode, zoom) {
            if (!video || video.readyState < 2 || !video.videoWidth) return false;
            const vr = video.videoWidth / video.videoHeight;
            const tr = w / h;
            let dw = w, dh = h;
            if (mode === 'cover') {
                if (vr > tr) {
                    dh = h;
                    dw = h * vr;
                } else {
                    dw = w;
                    dh = w / vr;
                }
            } else {
                if (vr > tr) {
                    dw = w;
                    dh = w / vr;
                } else {
                    dh = h;
                    dw = h * vr;
                }
            }
            const z = zoom || 1;
            dw *= z;
            dh *= z;
            const dx = x + (w - dw) / 2;
            const dy = y + (h - dh) / 2;
            ctx.drawImage(video, dx, dy, dw, dh);
            return true;
        }

        function drawRoundedCover(video, x, y, w, h, radius) {
            if (!video || video.readyState < 2 || !video.videoWidth) return false;
            const vr = video.videoWidth / video.videoHeight;
            const tr = w / h;
            let sx = 0, sy = 0, sw = video.videoWidth, sh = video.videoHeight;
            if (vr > tr) {
                sw = video.videoHeight * tr;
                sx = (video.videoWidth - sw) / 2;
            } else {
                sh = video.videoWidth / tr;
                sy = (video.videoHeight - sh) / 2;
            }

            ctx.save();
            ctx.beginPath();
            ctx.moveTo(x + radius, y);
            ctx.lineTo(x + w - radius, y);
            ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
            ctx.lineTo(x + w, y + h - radius);
            ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
            ctx.lineTo(x + radius, y + h);
            ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
            ctx.lineTo(x, y + radius);
            ctx.quadraticCurveTo(x, y, x + radius, y);
            ctx.closePath();
            ctx.clip();
            ctx.drawImage(video, sx, sy, sw, sh, x, y, w, h);
            ctx.restore();

            ctx.save();
            ctx.strokeStyle = '#38bdf8';
            ctx.lineWidth = 4;
            ctx.beginPath();
            ctx.roundRect ? ctx.roundRect(x, y, w, h, radius) : ctx.rect(x, y, w, h);
            ctx.stroke();
            ctx.restore();
            return true;
        }

        function drawFrame() {
            const W = canvas.width;
            const H = canvas.height;
            const grad = ctx.createLinearGradient(0, 0, W, H);
            grad.addColorStop(0, '#0a162b');
            grad.addColorStop(1, '#050b16');
            ctx.fillStyle = grad;
            ctx.fillRect(0, 0, W, H);

            const hasScreen = screenVideo && screenVideo.readyState >= 2;
            const hasCam = camVideo && camVideo.readyState >= 2;

            if (!hasScreen && !hasCam) {
                ctx.fillStyle = '#e2e8f0';
                ctx.font = 'bold 34px "Segoe UI", sans-serif';
                ctx.textAlign = 'center';
                ctx.fillText('Estudio Webcast listo', W / 2, H / 2 - 22);
                ctx.fillStyle = '#94a3b8';
                ctx.font = '21px "Segoe UI", sans-serif';
                ctx.fillText('1. Pulsa "Compartir Navegador / Pantalla" para mostrar App GEME', W / 2, H / 2 + 24);
                ctx.fillText('2. Pulsa "Activar Cámara + Mic" para aparecer en recuadro', W / 2, H / 2 + 58);
                return;
            }

            if (layoutMode === 'cam' && hasCam) {
                drawVideoScaled(camVideo, 0, 0, W, H, 'cover', 1);
                return;
            }

            if (layoutMode === 'screen' && hasScreen) {
                drawVideoScaled(screenVideo, 0, 0, W, H, screenFitMode, screenZoom);
                return;
            }

            // Default: PiP (screen full + camera in corner), or whichever single source is active
            if (hasScreen) {
                drawVideoScaled(screenVideo, 0, 0, W, H, screenFitMode, screenZoom);
                if (hasCam) {
                    const sz = pipSizes[pipSizeIdx];
                    const pw = sz.w, ph = sz.h, pad = 20;
                    const corner = pipCorners[pipCornerIdx];
                    let px = W - pw - pad;
                    let py = H - ph - pad;
                    if (corner === 'bl') { px = pad; py = H - ph - pad; }
                    if (corner === 'tr') { px = W - pw - pad; py = pad; }
                    drawRoundedCover(camVideo, px, py, pw, ph, 14);
                }
            } else if (hasCam) {
                drawVideoScaled(camVideo, 0, 0, W, H, 'cover', 1);
            }
        }

        // Unthrottled Web Worker ticker keeps 30fps canvas rendering alive even when
        // the presenter switches over to their App GEME browser tab!
        try {
            const workerBlob = new Blob(['setInterval(() => postMessage(1), 33);'], { type: 'application/javascript' });
            const ticker = new Worker(URL.createObjectURL(workerBlob));
            ticker.onmessage = drawFrame;
        } catch (_) {
            setInterval(drawFrame, 33);
        }
        drawFrame();

        // WHIP WebRTC Publisher
        let pc = null;
        let whipSessionUrl = null;
        let isPublishing = false;
        let liveStartedAt = null;
        let timerInterval = null;
        let queuedCandidates = [];
        let offerMeta = null;

        function parseOfferMeta(sdp) {
            const ret = { iceUfrag: '', icePwd: '', medias: [] };
            for (const line of sdp.split('\r\n')) {
                if (line.startsWith('m=')) ret.medias.push(line.slice(2));
                else if (!ret.iceUfrag && line.startsWith('a=ice-ufrag:')) ret.iceUfrag = line.slice(12);
                else if (!ret.icePwd && line.startsWith('a=ice-pwd:')) ret.icePwd = line.slice(10);
            }
            return ret;
        }

        function buildIceFragment(meta, candidates) {
            let frag = 'a=ice-options:trickle\r\n';
            const byMid = {};
            candidates.forEach((c) => {
                const idx = c.sdpMLineIndex ?? 0;
                if (!byMid[idx]) byMid[idx] = [];
                byMid[idx].push(c);
            });
            Object.keys(byMid).forEach((idx) => {
                const m = meta.medias[Number(idx)];
                if (!m) return;
                frag += `m=${m}\r\na=mid:${byMid[idx][0].sdpMid || idx}\r\na=ice-ufrag:${meta.iceUfrag}\r\na=ice-pwd:${meta.icePwd}\r\n`;
                byMid[idx].forEach((c) => {
                    if (c.candidate) frag += `a=${c.candidate}\r\n`;
                });
            });
            return frag;
        }

        function sendCandidates(candidates) {
            if (!whipSessionUrl || !offerMeta || candidates.length === 0) return;
            fetch(whipSessionUrl, {
                method: 'PATCH',
                headers: {
                    'Content-Type': 'application/trickle-ice-sdpfrag',
                    'If-Match': '*',
                },
                body: buildIceFragment(offerMeta, candidates),
            }).catch(() => {});
        }

        function updateTimer() {
            if (!liveStartedAt) return;
            const sec = Math.floor((Date.now() - liveStartedAt) / 1000);
            const m = String(Math.floor(sec / 60)).padStart(2, '0');
            const s = String(sec % 60).padStart(2, '0');
            timerEl.textContent = `${m}:${s}`;
        }

        function stopBroadcast(reason) {
            isPublishing = false;
            if (timerInterval) { clearInterval(timerInterval); timerInterval = null; }
            liveStartedAt = null;
            if (whipSessionUrl) {
                fetch(whipSessionUrl, { method: 'DELETE' }).catch(() => {});
                whipSessionUrl = null;
            }
            if (pc) {
                try { pc.close(); } catch (_) {}
                pc = null;
            }
            queuedCandidates = [];
            offerMeta = null;

            badgeEl.className = 'st-badge st-badge-idle';
            badgeEl.textContent = 'LISTO PARA EMITIR';
            liveOverlay.classList.remove('show');
            btnGoLive.className = 'st-btn st-btn-live';
            btnGoLive.innerHTML = '<i class="bi bi-record-circle-fill"></i> Salir en Vivo';
            btnGoLive.disabled = false;
            if (reason) setStatus(reason, '');
        }

        async function startBroadcast() {
            const whipUrl = whipInput.value.trim();
            const user = userInput.value.trim();
            const pass = passInput.value;

            if (!screenStream && !camStream) {
                setStatus('Primero activa tu Cámara o pulsa "Compartir Navegador / Pantalla".', 'err');
                return;
            }
            if (!whipUrl) {
                setStatus('Indica la URL WHIP de live.quorixtech.eu.', 'err');
                return;
            }
            if (!user || !pass) {
                setStatus('Escribe tu usuario y clave de emisión (LIVE_PUBLISH_PASS).', 'err');
                return;
            }

            try {
                localStorage.setItem('geme_live_user', user);
                sessionStorage.setItem('geme_live_pass', pass);
            } catch (_) {}

            ensureAudioMixer();
            attachAudioSources();

            btnGoLive.disabled = true;
            setStatus('Conectando señal H.264 con live.quorixtech.eu...', '');

            try {
                const authHeader = 'Basic ' + btoa(`${user}:${pass}`);

                // 1. OPTIONS for ICE servers
                let iceServers = [];
                try {
                    const optRes = await fetch(whipUrl, {
                        method: 'OPTIONS',
                        headers: { Authorization: authHeader },
                    });
                    const links = optRes.headers.get('Link');
                    if (links) {
                        iceServers = links.split(', ').map((l) => {
                            const m = l.match(/^<(.+?)>; rel="ice-server"/i);
                            return m ? { urls: [m[1]] } : null;
                        }).filter(Boolean);
                    }
                } catch (_) {}

                pc = new RTCPeerConnection({ iceServers });

                const canvasStream = canvas.captureStream(25);
                const videoTrack = canvasStream.getVideoTracks()[0];
                const videoTransceiver = pc.addTransceiver(videoTrack, {
                    direction: 'sendonly',
                    streams: [canvasStream],
                });

                // Prefer H.264 so BOTH HLS (.m3u8) and WebRTC (/webrtc/) work everywhere!
                if (typeof RTCRtpSender !== 'undefined' && RTCRtpSender.getCapabilities && videoTransceiver.setCodecPreferences) {
                    const caps = RTCRtpSender.getCapabilities('video');
                    if (caps && caps.codecs) {
                        const h264 = caps.codecs.filter((c) => c.mimeType.toLowerCase() === 'video/h264');
                        const others = caps.codecs.filter((c) => c.mimeType.toLowerCase() !== 'video/h264');
                        if (h264.length > 0) {
                            try { videoTransceiver.setCodecPreferences([...h264, ...others]); } catch (_) {}
                        }
                    }
                }

                const audioTrack = audioDest.stream.getAudioTracks()[0];
                if (audioTrack) {
                    pc.addTransceiver(audioTrack, { direction: 'sendonly', streams: [audioDest.stream] });
                }

                pc.onicecandidate = (evt) => {
                    if (!evt.candidate) return;
                    if (!whipSessionUrl) queuedCandidates.push(evt.candidate);
                    else sendCandidates([evt.candidate]);
                };

                pc.onconnectionstatechange = () => {
                    if (!pc) return;
                    if (pc.connectionState === 'connected') {
                        setStatus('¡EN VIVO! Tus invitados ya te ven en /webcast (y puedes cambiar a tu pestaña de App GEME sin que se corte).', 'ok');
                    } else if (pc.connectionState === 'failed' || pc.connectionState === 'closed') {
                        if (isPublishing) stopBroadcast('La conexión de transmisión se cerró. Puedes volver a pulsar "Salir en Vivo".');
                    }
                };

                const offer = await pc.createOffer();
                offerMeta = parseOfferMeta(offer.sdp);
                await pc.setLocalDescription(offer);

                const res = await fetch(whipUrl, {
                    method: 'POST',
                    headers: {
                        Authorization: authHeader,
                        'Content-Type': 'application/sdp',
                    },
                    body: offer.sdp,
                });

                if (res.status === 401) {
                    throw new Error('Usuario o clave de emisión incorrectos (401).');
                }
                if (res.status !== 201) {
                    throw new Error(`El servidor respondió con código ${res.status}.`);
                }

                const loc = res.headers.get('location');
                if (loc) {
                    whipSessionUrl = new URL(loc, whipUrl).toString();
                }

                const answerSdp = await res.text();
                await pc.setRemoteDescription(new RTCSessionDescription({ type: 'answer', sdp: answerSdp }));

                if (queuedCandidates.length > 0) {
                    sendCandidates(queuedCandidates);
                    queuedCandidates = [];
                }

                isPublishing = true;
                liveStartedAt = Date.now();
                updateTimer();
                timerInterval = setInterval(updateTimer, 1000);

                badgeEl.className = 'st-badge st-badge-live';
                badgeEl.innerHTML = '<span class="st-dot"></span> TRANSMITIENDO EN VIVO';
                liveOverlay.classList.add('show');
                btnGoLive.className = 'st-btn st-btn-stop';
                btnGoLive.innerHTML = '<i class="bi bi-stop-circle-fill"></i> Detener Transmisión';
                btnGoLive.disabled = false;
                setStatus('Conectando señal de video en vivo...', 'ok');
            } catch (err) {
                stopBroadcast('');
                setStatus('Error al iniciar transmisión: ' + (err.message || err), 'err');
            }
        }

        btnGoLive.addEventListener('click', function () {
            if (isPublishing) {
                stopBroadcast('Transmisión detenida.');
            } else {
                startBroadcast();
            }
        });

        window.addEventListener('beforeunload', () => {
            if (isPublishing) stopBroadcast('');
        });

        // Live Chat Sidebar polling
        let lastChatSig = '';

        function moderate(id, action) {
            fetch(`/settings/webcast/messages/${id}/${action}`, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': CSRF_TOKEN, Accept: 'application/json' },
            }).then(() => pollChat()).catch(() => {});
        }

        function pollChat() {
            fetch(STATE_URL, { headers: { Accept: 'application/json' }, cache: 'no-store' })
                .then((r) => (r.ok ? r.json() : null))
                .then((state) => {
                    if (!state) return;
                    viewersEl.textContent = String(state.viewers || 0);
                    const sig = JSON.stringify(state.messages || []);
                    if (sig === lastChatSig) return;
                    lastChatSig = sig;

                    const nearBottom = (chatFeed.scrollHeight - chatFeed.scrollTop - chatFeed.clientHeight) < 80;
                    chatFeed.innerHTML = '';

                    if (!state.messages || state.messages.length === 0) {
                        const empty = document.createElement('div');
                        empty.style.cssText = 'font-size:12.5px; color:var(--muted);';
                        empty.textContent = 'Aún no hay comentarios. Los mensajes de tus invitados aparecerán aquí al instante.';
                        chatFeed.appendChild(empty);
                        return;
                    }

                    state.messages.forEach((m) => {
                        const card = document.createElement('div');
                        card.className = 'st-msg' + (m.is_host ? ' is-host' : '');
                        const top = document.createElement('div');
                        top.className = 'st-msg-top';

                        const name = document.createElement('span');
                        name.className = 'st-msg-name';
                        name.textContent = m.author_name + (m.is_host ? ' · Anfitrión' : '');

                        const controls = document.createElement('span');
                        const pinBtn = document.createElement('button');
                        pinBtn.type = 'button';
                        pinBtn.className = 'st-mod-btn' + (m.is_pinned ? ' active' : '');
                        pinBtn.title = 'Fijar';
                        pinBtn.innerHTML = '<i class="bi bi-pin-angle-fill"></i>';
                        pinBtn.addEventListener('click', () => moderate(m.id, 'pin'));

                        const hideBtn = document.createElement('button');
                        hideBtn.type = 'button';
                        hideBtn.className = 'st-mod-btn';
                        hideBtn.title = 'Ocultar';
                        hideBtn.innerHTML = '<i class="bi bi-trash"></i>';
                        hideBtn.addEventListener('click', () => moderate(m.id, 'hide'));

                        controls.appendChild(pinBtn);
                        controls.appendChild(hideBtn);
                        top.appendChild(name);
                        top.appendChild(controls);

                        const body = document.createElement('div');
                        body.textContent = m.body;

                        card.appendChild(top);
                        card.appendChild(body);
                        chatFeed.appendChild(card);
                    });

                    if (nearBottom) chatFeed.scrollTop = chatFeed.scrollHeight;
                })
                .catch(() => {});
        }

        chatForm.addEventListener('submit', function (e) {
            e.preventDefault();
            const text = hostMsgInput.value.trim();
            if (!text) return;
            fetch(POST_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({ author_name: HOST_NAME, body: text, website: '' }),
            }).then((r) => {
                if (r.ok) {
                    hostMsgInput.value = '';
                    pollChat();
                }
            }).catch(() => {});
        });

        pollChat();
        setInterval(pollChat, 3000);
    })();
    </script>
</body>
</html>
