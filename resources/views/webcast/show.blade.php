<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $config['title'] }} · Webcast en Vivo</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js"></script>
    <style>
        :root {
            --bg: #08101e;
            --panel: #0f1b2e;
            --panel-2: #14243d;
            --border: rgba(148, 163, 184, 0.18);
            --text: #f1f5f9;
            --muted: #94a3b8;
            --accent: #38bdf8;
            --live: #ef4444;
            --gold: #f59e0b;
            --green: #22c55e;
        }
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            background: var(--bg);
            color: var(--text);
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, sans-serif;
            min-height: 100vh;
        }
        .wc-topbar {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 10px 18px;
            background: rgba(15, 27, 46, 0.96);
            border-bottom: 1px solid var(--border);
            position: sticky;
            top: 0;
            z-index: 30;
        }
        .wc-brand {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 0;
        }
        .wc-brand-name {
            font-weight: 700;
            font-size: 15px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        .wc-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 0.03em;
            white-space: nowrap;
        }
        .wc-pill-live {
            background: rgba(239, 68, 68, 0.18);
            color: #fca5a5;
            border: 1px solid rgba(239, 68, 68, 0.5);
        }
        .wc-pill-wait {
            background: rgba(245, 158, 11, 0.16);
            color: #fcd34d;
            border: 1px solid rgba(245, 158, 11, 0.45);
        }
        .wc-pill-viewers {
            background: rgba(56, 189, 248, 0.14);
            color: #bae6fd;
            border: 1px solid rgba(56, 189, 248, 0.35);
            font-weight: 600;
        }
        .wc-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: var(--live);
            box-shadow: 0 0 8px var(--live);
            animation: pulseDot 1.5s infinite;
        }
        @keyframes pulseDot {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.8); }
        }
        .wc-top-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .wc-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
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
        .wc-btn:hover { background: #1c3152; border-color: rgba(148, 163, 184, 0.4); }
        .wc-btn-cta {
            background: linear-gradient(135deg, #16a34a, #15803d);
            border-color: rgba(74, 222, 128, 0.45);
            color: #fff;
        }
        .wc-btn-cta:hover { background: linear-gradient(135deg, #22c55e, #16a34a); }

        .wc-main {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 380px;
            height: calc(100vh - 53px);
        }
        .wc-stage-col {
            display: flex;
            flex-direction: column;
            min-width: 0;
            overflow-y: auto;
            padding: 16px 18px 20px;
            gap: 14px;
        }
        .wc-video-frame {
            position: relative;
            width: 100%;
            aspect-ratio: 16 / 9;
            background: #020617;
            border-radius: 14px;
            overflow: hidden;
            border: 1px solid var(--border);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.45);
            flex-shrink: 0;
        }
        .wc-video-frame:fullscreen {
            border-radius: 0;
            border: 0;
        }
        .wc-fs-btn {
            position: absolute;
            bottom: 14px;
            right: 14px;
            z-index: 10;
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
        .wc-fs-btn:hover { background: rgba(2, 132, 199, 0.9); border-color: #38bdf8; }
        .wc-video-frame video,
        .wc-video-frame iframe {
            width: 100%;
            height: 100%;
            border: 0;
            display: block;
            background: #000;
        }
        .wc-standby {
            position: absolute;
            inset: 0;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            text-align: center;
            padding: 24px;
            background: radial-gradient(circle at 50% 30%, #172a4a 0%, #070e1c 75%);
            z-index: 5;
        }
        .wc-standby-icon {
            width: 68px;
            height: 68px;
            border-radius: 50%;
            background: rgba(56, 189, 248, 0.14);
            border: 1px solid rgba(56, 189, 248, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 30px;
            color: var(--accent);
            margin-bottom: 14px;
        }
        .wc-standby h2 {
            margin: 0 0 8px;
            font-size: 22px;
        }
        .wc-standby p {
            margin: 0;
            color: var(--muted);
            max-width: 460px;
            line-height: 1.45;
            font-size: 14px;
        }
        .wc-unmute-btn {
            position: absolute;
            top: 14px;
            right: 14px;
            z-index: 10;
            background: rgba(15, 23, 42, 0.88);
            color: #fff;
            border: 1px solid rgba(56, 189, 248, 0.6);
            border-radius: 999px;
            padding: 8px 14px;
            font-size: 13px;
            font-weight: 700;
            cursor: pointer;
            display: none;
            align-items: center;
            gap: 6px;
            box-shadow: 0 8px 20px rgba(0, 0, 0, 0.45);
        }
        .wc-unmute-btn.show { display: inline-flex; }

        .wc-info-card {
            background: var(--panel);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 14px 16px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
        }
        .wc-info-title {
            margin: 0 0 4px;
            font-size: 19px;
            font-weight: 700;
        }
        .wc-info-sub {
            margin: 0;
            color: var(--muted);
            font-size: 14px;
        }

        .wc-chat-col {
            display: flex;
            flex-direction: column;
            background: var(--panel);
            border-left: 1px solid var(--border);
            height: 100%;
            min-height: 0;
        }
        .wc-chat-header {
            padding: 12px 16px;
            border-bottom: 1px solid var(--border);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
        }
        .wc-chat-header h3 {
            margin: 0;
            font-size: 15px;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .wc-pinned {
            display: none;
            background: rgba(245, 158, 11, 0.14);
            border-bottom: 1px solid rgba(245, 158, 11, 0.35);
            padding: 10px 14px;
            font-size: 13px;
        }
        .wc-pinned.show { display: block; }
        .wc-pinned-label {
            color: #fbbf24;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            margin-bottom: 3px;
        }
        .wc-chat-feed {
            flex: 1 1 auto;
            overflow-y: auto;
            padding: 12px 14px;
            display: flex;
            flex-direction: column;
            gap: 10px;
            min-height: 0;
        }
        .wc-welcome {
            background: rgba(56, 189, 248, 0.1);
            border: 1px solid rgba(56, 189, 248, 0.25);
            border-radius: 10px;
            padding: 10px 12px;
            font-size: 13px;
            color: #e0f2fe;
            line-height: 1.4;
        }
        .wc-msg {
            background: var(--panel-2);
            border: 1px solid var(--border);
            border-radius: 10px;
            padding: 9px 11px;
            font-size: 13.5px;
            line-height: 1.4;
            word-break: break-word;
        }
        .wc-msg.is-host {
            background: rgba(245, 158, 11, 0.12);
            border-color: rgba(245, 158, 11, 0.42);
        }
        .wc-msg-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 4px;
        }
        .wc-msg-author {
            font-weight: 700;
            font-size: 13px;
            color: #bae6fd;
            display: flex;
            align-items: center;
            gap: 6px;
            flex-wrap: wrap;
        }
        .wc-msg.is-host .wc-msg-author { color: #fde68a; }
        .wc-host-badge {
            background: var(--gold);
            color: #111827;
            font-size: 10px;
            font-weight: 800;
            padding: 1px 6px;
            border-radius: 4px;
            text-transform: uppercase;
        }
        .wc-msg-meta {
            display: flex;
            align-items: center;
            gap: 6px;
            color: var(--muted);
            font-size: 11px;
            flex-shrink: 0;
        }
        .wc-mod-btn {
            background: transparent;
            border: 0;
            color: var(--muted);
            cursor: pointer;
            padding: 2px 4px;
            border-radius: 4px;
            font-size: 12px;
        }
        .wc-mod-btn:hover { background: rgba(255,255,255,0.08); color: #fff; }
        .wc-mod-btn.active { color: #fbbf24; }
        .wc-msg-body {
            color: var(--text);
            white-space: pre-wrap;
        }

        .wc-chat-form {
            border-top: 1px solid var(--border);
            padding: 12px 14px;
            background: rgba(8, 16, 30, 0.7);
            display: flex;
            flex-direction: column;
            gap: 8px;
        }
        .wc-input-row {
            display: flex;
            gap: 6px;
        }
        .wc-input {
            width: 100%;
            background: #0b1526;
            color: var(--text);
            border: 1px solid var(--border);
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 13.5px;
            outline: none;
        }
        .wc-input:focus { border-color: var(--accent); }
        .wc-send-btn {
            background: #0284c7;
            color: #fff;
            border: 0;
            border-radius: 8px;
            padding: 8px 14px;
            font-weight: 700;
            font-size: 13.5px;
            cursor: pointer;
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        .wc-send-btn:hover { background: #0ea5e9; }
        .wc-send-btn:disabled { opacity: 0.55; cursor: not-allowed; }
        .wc-contact-toggle {
            background: none;
            border: 0;
            color: var(--muted);
            font-size: 11.5px;
            text-align: left;
            padding: 0;
            cursor: pointer;
        }
        .wc-contact-toggle:hover { color: var(--accent); }
        .wc-form-error {
            color: #fca5a5;
            font-size: 12px;
            display: none;
        }
        .wc-form-error.show { display: block; }
        .wc-chat-paused {
            text-align: center;
            color: var(--muted);
            font-size: 13px;
            padding: 8px 4px;
            display: none;
        }
        .wc-hp { position: absolute; left: -9999px; opacity: 0; pointer-events: none; }

        @media (max-width: 960px) {
            .wc-main {
                grid-template-columns: 1fr;
                height: auto;
                min-height: calc(100vh - 53px);
            }
            .wc-stage-col {
                padding: 10px 12px;
                overflow: visible;
            }
            .wc-video-frame {
                max-height: none;
                border-radius: 10px;
            }
            .wc-chat-col {
                border-left: 0;
                border-top: 1px solid var(--border);
                height: 62vh;
                min-height: 380px;
            }
            .wc-info-title { font-size: 16px; }
        }
    </style>
</head>
<body>
    <header class="wc-topbar">
        <div class="wc-brand">
            <span class="wc-brand-name">{{ $config['business_name'] }}</span>
            <span id="wc-status-pill" class="wc-pill {{ $initialState['is_live'] ? 'wc-pill-live' : 'wc-pill-wait' }}">
                <span class="wc-dot" id="wc-status-dot" style="{{ $initialState['is_live'] ? '' : 'display:none;' }}"></span>
                <span id="wc-status-text">{{ $initialState['is_live'] ? 'EN VIVO' : 'SALA DE ESPERA' }}</span>
            </span>
            <span class="wc-pill wc-pill-viewers" title="Asistentes conectados">
                <i class="bi bi-people-fill"></i>
                <span id="wc-viewers">{{ $initialState['viewers'] }}</span>
            </span>
        </div>

        <div class="wc-top-actions">
            <button type="button" class="wc-btn" id="wc-share-btn">
                <i class="bi bi-share"></i> Compartir enlace
            </button>
            @if($isAdmin && $studioUrl)
                <a href="{{ $studioUrl }}" class="wc-btn" style="background:#b91c1c; border-color:#f87171; color:#fff;">
                    <i class="bi bi-camera-video-fill"></i> Estudio (Transmitir)
                </a>
            @endif
            @if($isAdmin && $settingsUrl)
                <a href="{{ $settingsUrl }}" class="wc-btn">
                    <i class="bi bi-sliders"></i> Panel Webcast
                </a>
            @endif
        </div>
    </header>

    <main class="wc-main">
        <section class="wc-stage-col">
            <div class="wc-video-frame" id="wc-video-frame">
                <video id="wc-video" playsinline controls muted autoplay style="display:none;"></video>
                <iframe id="wc-iframe" allow="autoplay; fullscreen; picture-in-picture" allowfullscreen style="display:none;"></iframe>

                <button type="button" class="wc-unmute-btn" id="wc-unmute-btn">
                    <i class="bi bi-volume-up-fill"></i> Activar sonido
                </button>
                <button type="button" class="wc-fs-btn" id="wc-fs-btn" title="Ver video en pantalla completa">
                    <i class="bi bi-arrows-fullscreen"></i> Pantalla completa
                </button>

                <div class="wc-standby" id="wc-standby">
                    <div class="wc-standby-icon"><i class="bi bi-broadcast"></i></div>
                    <h2 id="wc-standby-title">La transmisión comenzará en breve</h2>
                    <p id="wc-standby-msg">
                        Ya estás dentro de la sala. No necesitas registrarte ni usar clave: mientras inicia el video, puedes saludar o dejar tus preguntas en el chat.
                    </p>
                </div>
            </div>

            <div class="wc-info-card">
                <div>
                    <h1 class="wc-info-title" id="wc-title">{{ $initialState['title'] }}</h1>
                    <p class="wc-info-sub" id="wc-subtitle">{{ $initialState['subtitle'] }}</p>
                </div>
                <div id="wc-cta-wrap" style="{{ $initialState['cta_url'] !== '' ? '' : 'display:none;' }}">
                    <a id="wc-cta-link"
                       href="{{ $initialState['cta_url'] ?: '#' }}"
                       target="_blank"
                       rel="noopener"
                       class="wc-btn wc-btn-cta">
                        <i class="bi bi-whatsapp"></i>
                        <span id="wc-cta-label">{{ $initialState['cta_label'] ?: 'Solicitar información' }}</span>
                    </a>
                </div>
            </div>
        </section>

        <aside class="wc-chat-col">
            <div class="wc-chat-header">
                <h3><i class="bi bi-chat-dots-fill" style="color: var(--accent);"></i> Chat en vivo</h3>
                <span style="font-size:12px; color:var(--muted);" id="wc-chat-badge">Sin registro</span>
            </div>

            <div class="wc-pinned" id="wc-pinned">
                <div class="wc-pinned-label"><i class="bi bi-pin-angle-fill"></i> Mensaje fijado</div>
                <div id="wc-pinned-text"></div>
            </div>

            <div class="wc-chat-feed" id="wc-chat-feed"></div>

            <div class="wc-chat-paused" id="wc-chat-paused">
                <i class="bi bi-pause-circle"></i> El chat está pausado temporalmente por el presentador.
            </div>

            <form class="wc-chat-form" id="wc-chat-form" autocomplete="off">
                <input type="text" name="website" class="wc-hp" tabindex="-1" autocomplete="off">

                <div class="wc-input-row">
                    <input type="text"
                           id="wc-author-name"
                           class="wc-input"
                           maxlength="60"
                           placeholder="Tu nombre (ej. María · Bodegón Central)"
                           value="{{ $hostDisplayName }}"
                           required>
                </div>

                @if(!$isAdmin)
                    <button type="button" class="wc-contact-toggle" id="wc-contact-toggle">
                        + Dejar mi WhatsApp para que me contacten (opcional, solo lo ve el anfitrión)
                    </button>
                    <input type="text"
                           id="wc-author-contact"
                           class="wc-input"
                           maxlength="60"
                           placeholder="Tu WhatsApp o ciudad (privado, no sale en el chat)"
                           style="display:none;">
                @endif

                <div class="wc-input-row">
                    <input type="text"
                           id="wc-message-body"
                           class="wc-input"
                           maxlength="500"
                           placeholder="{{ $isAdmin ? 'Escribe como Anfitrión...' : 'Escribe tu comentario o pregunta...' }}"
                           required>
                    <button type="submit" class="wc-send-btn" id="wc-send-btn">
                        <i class="bi bi-send-fill"></i>
                    </button>
                </div>
                <div class="wc-form-error" id="wc-form-error"></div>
            </form>
        </aside>
    </main>

    <script>
    (function () {
        const STATE_URL = @json($stateUrl);
        const POST_URL = @json($postUrl);
        const IS_ADMIN = @json($isAdmin);
        const CSRF_TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        const INITIAL_STATE = @json($initialState);

        // Anonymous persistent viewer ID for live presence counter
        let viewerId = '';
        try {
            viewerId = localStorage.getItem('geme_wc_vid') || '';
            if (!viewerId) {
                viewerId = 'v_' + Math.random().toString(36).slice(2) + Date.now().toString(36);
                localStorage.setItem('geme_wc_vid', viewerId);
            }
        } catch (_) {
            viewerId = 'v_' + Math.random().toString(36).slice(2);
        }

        const els = {
            video: document.getElementById('wc-video'),
            iframe: document.getElementById('wc-iframe'),
            standby: document.getElementById('wc-standby'),
            standbyTitle: document.getElementById('wc-standby-title'),
            standbyMsg: document.getElementById('wc-standby-msg'),
            unmuteBtn: document.getElementById('wc-unmute-btn'),
            statusPill: document.getElementById('wc-status-pill'),
            statusDot: document.getElementById('wc-status-dot'),
            statusText: document.getElementById('wc-status-text'),
            viewers: document.getElementById('wc-viewers'),
            title: document.getElementById('wc-title'),
            subtitle: document.getElementById('wc-subtitle'),
            ctaWrap: document.getElementById('wc-cta-wrap'),
            ctaLink: document.getElementById('wc-cta-link'),
            ctaLabel: document.getElementById('wc-cta-label'),
            pinned: document.getElementById('wc-pinned'),
            pinnedText: document.getElementById('wc-pinned-text'),
            feed: document.getElementById('wc-chat-feed'),
            form: document.getElementById('wc-chat-form'),
            paused: document.getElementById('wc-chat-paused'),
            nameInput: document.getElementById('wc-author-name'),
            contactToggle: document.getElementById('wc-contact-toggle'),
            contactInput: document.getElementById('wc-author-contact'),
            bodyInput: document.getElementById('wc-message-body'),
            sendBtn: document.getElementById('wc-send-btn'),
            formError: document.getElementById('wc-form-error'),
            shareBtn: document.getElementById('wc-share-btn'),
        };

        // Restore saved viewer name for convenience
        if (!IS_ADMIN && els.nameInput) {
            try {
                const savedName = localStorage.getItem('geme_wc_name');
                if (savedName && !els.nameInput.value) {
                    els.nameInput.value = savedName;
                }
            } catch (_) {}
        }

        if (els.contactToggle && els.contactInput) {
            els.contactToggle.addEventListener('click', function () {
                const showing = els.contactInput.style.display !== 'none';
                els.contactInput.style.display = showing ? 'none' : 'block';
                if (!showing) els.contactInput.focus();
            });
        }

        els.shareBtn.addEventListener('click', async function () {
            const url = window.location.href;
            try {
                if (navigator.share) {
                    await navigator.share({ title: els.title.textContent, url: url });
                    return;
                }
                await navigator.clipboard.writeText(url);
                els.shareBtn.innerHTML = '<i class="bi bi-check2"></i> Enlace copiado';
                setTimeout(() => {
                    els.shareBtn.innerHTML = '<i class="bi bi-share"></i> Compartir enlace';
                }, 2200);
            } catch (_) {
                prompt('Copia este enlace para compartir:', url);
            }
        });

        let activeStreamKey = '';
        let hlsInstance = null;
        let retryTimer = null;
        let lastMessagesSignature = '';

        function stopPlayer() {
            if (retryTimer) { clearTimeout(retryTimer); retryTimer = null; }
            if (hlsInstance) {
                try { hlsInstance.destroy(); } catch (_) {}
                hlsInstance = null;
            }
            els.video.pause();
            els.video.removeAttribute('src');
            els.video.load();
            els.video.style.display = 'none';
            els.iframe.src = 'about:blank';
            els.iframe.style.display = 'none';
            els.unmuteBtn.classList.remove('show');
        }

        els.unmuteBtn.addEventListener('click', function () {
            els.video.muted = false;
            els.video.volume = 1;
            els.video.play().catch(() => {});
            els.unmuteBtn.classList.remove('show');
        });

        const videoFrame = document.getElementById('wc-video-frame');
        const fsBtn = document.getElementById('wc-fs-btn');
        if (fsBtn && videoFrame) {
            fsBtn.addEventListener('click', function () {
                if (!document.fullscreenElement) {
                    (videoFrame.requestFullscreen || videoFrame.webkitRequestFullscreen)?.call(videoFrame);
                } else {
                    document.exitFullscreen?.();
                }
            });
            document.addEventListener('fullscreenchange', function () {
                fsBtn.innerHTML = document.fullscreenElement
                    ? '<i class="bi bi-fullscreen-exit"></i> Salir'
                    : '<i class="bi bi-arrows-fullscreen"></i> Pantalla completa';
            });
        }

        function deriveWebrtcFallback(hlsUrl) {
            const m = String(hlsUrl || '').match(/^(https?:\/\/[^/]+)\/hls\/(.+?)\/index\.m3u8/i);
            if (!m) return '';
            return m[1] + '/webrtc/' + m[2].replace(/^\/+|\/+$/g, '') + '/?controls=1&muted=1&autoplay=1';
        }

        function switchToIframe(url) {
            stopPlayer();
            els.standby.style.display = 'none';
            els.iframe.style.display = 'block';
            let embedUrl = url;
            if (embedUrl.indexOf('/webrtc/') !== -1 && embedUrl.indexOf('?') === -1) {
                embedUrl += '?controls=1&muted=1&autoplay=1';
            }
            els.iframe.src = embedUrl;
        }

        function attachHls(url, attempt) {
            const tries = attempt || 1;
            if (hlsInstance) {
                try { hlsInstance.destroy(); } catch (_) {}
                hlsInstance = null;
            }

            const startPlay = () => {
                els.standby.style.display = 'none';
                els.video.style.display = 'block';
                els.video.muted = true;
                els.video.play().then(() => {
                    if (els.video.muted) els.unmuteBtn.classList.add('show');
                }).catch(() => {
                    els.unmuteBtn.classList.add('show');
                });
            };

            if (window.Hls && window.Hls.isSupported()) {
                hlsInstance = new window.Hls({
                    lowLatencyMode: true,
                    liveSyncDurationCount: 3,
                    maxLiveSyncPlaybackRate: 1.3,
                });
                hlsInstance.loadSource(url);
                hlsInstance.attachMedia(els.video);
                hlsInstance.on(window.Hls.Events.MANIFEST_PARSED, startPlay);
                hlsInstance.on(window.Hls.Events.ERROR, function (_, data) {
                    if (data && data.fatal) {
                        try { hlsInstance.destroy(); } catch (_) {}
                        hlsInstance = null;
                        // If HLS fails repeatedly (e.g. mobile codec mismatch), auto-fallback to WebRTC player
                        const webrtcFallback = deriveWebrtcFallback(url);
                        if (webrtcFallback && tries >= 2 && data.type === window.Hls.ErrorTypes.MEDIA_ERROR) {
                            switchToIframe(webrtcFallback);
                            return;
                        }
                        els.standby.style.display = 'flex';
                        els.standbyTitle.textContent = 'Conectando con la transmisión en vivo...';
                        els.standbyMsg.textContent = 'Si el presentador está arrancando el video, se conectará solo en unos segundos.';
                        retryTimer = setTimeout(() => {
                            if (activeStreamKey === 'hls|' + url) attachHls(url, tries + 1);
                        }, 3500);
                    }
                });
            } else {
                // iOS Safari / browsers without MSE: prefer WebRTC player for MediaMTX streams (supports Opus + <1s latency)
                const webrtcFallback = deriveWebrtcFallback(url);
                if (webrtcFallback) {
                    switchToIframe(webrtcFallback);
                    return;
                }
                if (els.video.canPlayType('application/vnd.apple.mpegurl')) {
                    els.video.src = url;
                    els.video.addEventListener('loadedmetadata', startPlay, { once: true });
                } else {
                    els.standby.style.display = 'flex';
                    els.standbyTitle.textContent = 'Tu navegador no soporta video HLS';
                    els.standbyMsg.textContent = 'Abre este enlace en Chrome, Safari o Edge para ver la transmisión.';
                }
            }
        }

        function syncStream(state) {
            const key = state.is_live ? (state.stream_kind + '|' + state.stream_url) : 'off';
            if (key === activeStreamKey) return;
            activeStreamKey = key;
            stopPlayer();

            if (!state.is_live || !state.stream_url) {
                els.standby.style.display = 'flex';
                els.standbyTitle.textContent = 'La transmisión comenzará en breve';
                els.standbyMsg.textContent = 'Ya estás dentro de la sala. No necesitas registrarte ni usar clave: deja tus saludos o preguntas en el chat.';
                return;
            }

            if (state.stream_kind === 'hls') {
                els.standby.style.display = 'flex';
                els.standbyTitle.textContent = 'Conectando con la transmisión en vivo...';
                els.standbyMsg.textContent = 'Esperando señal de video. Puedes ir escribiendo en el chat.';
                attachHls(state.stream_url);
            } else if (state.stream_kind === 'video') {
                els.standby.style.display = 'none';
                els.video.style.display = 'block';
                els.video.src = state.stream_url;
                els.video.muted = true;
                els.video.play().then(() => {
                    if (els.video.muted) els.unmuteBtn.classList.add('show');
                }).catch(() => {
                    els.unmuteBtn.classList.add('show');
                });
            } else {
                els.standby.style.display = 'none';
                els.iframe.style.display = 'block';
                let embedUrl = state.stream_url;
                if (embedUrl.indexOf('/webrtc/') !== -1 && embedUrl.indexOf('?') === -1) {
                    embedUrl += '?controls=1&muted=1&autoplay=1';
                }
                els.iframe.src = embedUrl;
            }
        }

        function moderateMessage(id, action) {
            const url = `/settings/webcast/messages/${id}/${action}`;
            fetch(url, {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                    'Accept': 'application/json',
                },
            }).then(() => fetchState()).catch(() => {});
        }

        function renderChat(state) {
            const sig = JSON.stringify({
                w: state.welcome_message,
                p: state.pinned,
                m: state.messages,
            });
            if (sig === lastMessagesSignature) return;
            lastMessagesSignature = sig;

            // Pinned banner
            if (state.pinned) {
                els.pinnedText.textContent = `${state.pinned.author_name}: ${state.pinned.body}`;
                els.pinned.classList.add('show');
            } else {
                els.pinned.classList.remove('show');
                els.pinnedText.textContent = '';
            }

            const nearBottom = (els.feed.scrollHeight - els.feed.scrollTop - els.feed.clientHeight) < 80;
            els.feed.innerHTML = '';

            if (state.welcome_message) {
                const welcomeDiv = document.createElement('div');
                welcomeDiv.className = 'wc-welcome';
                welcomeDiv.textContent = state.welcome_message;
                els.feed.appendChild(welcomeDiv);
            }

            (state.messages || []).forEach((msg) => {
                const card = document.createElement('div');
                card.className = 'wc-msg' + (msg.is_host ? ' is-host' : '');

                const head = document.createElement('div');
                head.className = 'wc-msg-head';

                const author = document.createElement('div');
                author.className = 'wc-msg-author';
                const nameSpan = document.createElement('span');
                nameSpan.textContent = msg.author_name;
                author.appendChild(nameSpan);

                if (msg.is_host) {
                    const badge = document.createElement('span');
                    badge.className = 'wc-host-badge';
                    badge.textContent = 'Anfitrión';
                    author.appendChild(badge);
                }

                const meta = document.createElement('div');
                meta.className = 'wc-msg-meta';
                const timeSpan = document.createElement('span');
                timeSpan.textContent = msg.time || '';
                meta.appendChild(timeSpan);

                if (IS_ADMIN) {
                    const pinBtn = document.createElement('button');
                    pinBtn.type = 'button';
                    pinBtn.className = 'wc-mod-btn' + (msg.is_pinned ? ' active' : '');
                    pinBtn.title = msg.is_pinned ? 'Desfijar' : 'Fijar arriba';
                    pinBtn.innerHTML = '<i class="bi bi-pin-angle-fill"></i>';
                    pinBtn.addEventListener('click', () => moderateMessage(msg.id, 'pin'));
                    meta.appendChild(pinBtn);

                    const hideBtn = document.createElement('button');
                    hideBtn.type = 'button';
                    hideBtn.className = 'wc-mod-btn';
                    hideBtn.title = 'Ocultar comentario';
                    hideBtn.innerHTML = '<i class="bi bi-trash"></i>';
                    hideBtn.addEventListener('click', () => moderateMessage(msg.id, 'hide'));
                    meta.appendChild(hideBtn);
                }

                head.appendChild(author);
                head.appendChild(meta);

                const body = document.createElement('div');
                body.className = 'wc-msg-body';
                body.textContent = msg.body;

                card.appendChild(head);
                card.appendChild(body);
                els.feed.appendChild(card);
            });

            if (nearBottom) {
                els.feed.scrollTop = els.feed.scrollHeight;
            }
        }

        function applyState(state) {
            els.title.textContent = state.title || 'Presentación en vivo';
            els.subtitle.textContent = state.subtitle || '';
            els.viewers.textContent = String(state.viewers || 1);

            if (state.is_live) {
                els.statusPill.className = 'wc-pill wc-pill-live';
                els.statusDot.style.display = 'inline-block';
                els.statusText.textContent = 'EN VIVO';
            } else {
                els.statusPill.className = 'wc-pill wc-pill-wait';
                els.statusDot.style.display = 'none';
                els.statusText.textContent = 'SALA DE ESPERA';
            }

            if (state.cta_url) {
                els.ctaWrap.style.display = 'block';
                els.ctaLink.href = state.cta_url;
                els.ctaLabel.textContent = state.cta_label || 'Solicitar información';
            } else {
                els.ctaWrap.style.display = 'none';
            }

            if (state.chat_enabled || IS_ADMIN) {
                els.form.style.display = 'flex';
                els.paused.style.display = 'none';
            } else {
                els.form.style.display = 'none';
                els.paused.style.display = 'block';
            }

            syncStream(state);
            renderChat(state);
        }

        function fetchState() {
            fetch(`${STATE_URL}?v=${encodeURIComponent(viewerId)}`, {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
            })
                .then((r) => (r.ok ? r.json() : null))
                .then((data) => { if (data) applyState(data); })
                .catch(() => {});
        }

        els.form.addEventListener('submit', function (e) {
            e.preventDefault();
            els.formError.classList.remove('show');
            els.formError.textContent = '';

            const authorName = els.nameInput.value.trim();
            const body = els.bodyInput.value.trim();
            const authorContact = els.contactInput ? els.contactInput.value.trim() : '';

            if (authorName.length < 2) {
                els.formError.textContent = 'Escribe tu nombre para comentar.';
                els.formError.classList.add('show');
                els.nameInput.focus();
                return;
            }
            if (!body) return;

            if (!IS_ADMIN) {
                try { localStorage.setItem('geme_wc_name', authorName); } catch (_) {}
            }

            els.sendBtn.disabled = true;

            fetch(POST_URL, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': CSRF_TOKEN,
                },
                body: JSON.stringify({
                    author_name: authorName,
                    author_contact: authorContact,
                    body: body,
                    website: '',
                }),
            })
                .then(async (res) => {
                    const data = await res.json().catch(() => ({}));
                    if (!res.ok) {
                        throw new Error(data.message || 'No se pudo enviar el comentario. Intenta en unos segundos.');
                    }
                    els.bodyInput.value = '';
                    fetchState();
                    els.feed.scrollTop = els.feed.scrollHeight;
                })
                .catch((err) => {
                    els.formError.textContent = err.message || 'Error al enviar el mensaje.';
                    els.formError.classList.add('show');
                })
                .finally(() => {
                    els.sendBtn.disabled = false;
                    els.bodyInput.focus();
                });
        });

        applyState(INITIAL_STATE);
        setInterval(fetchState, 3000);
    })();
    </script>
</body>
</html>
