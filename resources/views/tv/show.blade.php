<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>{{ $initialPayload['config']['title'] ?? 'Pantalla Smart TV' }} — GEME</title>
<style>
  :root {
    --bg-1: #070d1a;
    --bg-2: #0f1b33;
    --surface: rgba(17, 29, 54, 0.88);
    --surface-border: rgba(94, 162, 255, 0.24);
    --cyan: #22d3ee;
    --amber: #f59e0b;
    --amber-bg: rgba(245, 158, 11, 0.16);
    --green: #10b981;
    --text: #f8fafc;
    --muted: #94a3b8;
  }

  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body {
    width: 100%; height: 100%;
    overflow: hidden;
    background: radial-gradient(circle at 15% 10%, #162a52 0%, var(--bg-2) 45%, var(--bg-1) 100%);
    color: var(--text);
    font-family: 'Segoe UI', system-ui, -apple-system, Roboto, Arial, sans-serif;
    user-select: none;
  }
  body.cursor-hidden { cursor: none; }

  .app { display: flex; flex-direction: column; width: 100vw; height: 100vh; position: relative; }

  /* Top bar */
  .topbar {
    display: flex; align-items: center; justify-content: space-between;
    padding: 1.3vh 2.4vw;
    background: rgba(7, 13, 26, 0.82);
    border-bottom: 1px solid var(--surface-border);
    gap: 1.2vw;
    z-index: 10;
  }
  .brand { display: flex; align-items: center; gap: 0.9vw; min-width: 0; }
  .brand-logo {
    width: 5vh; height: 5vh; border-radius: 50%; object-fit: cover;
    border: 2px solid var(--cyan); background: #fff; flex-shrink: 0;
  }
  .brand-title {
    font-size: clamp(14px, 2.2vh, 30px); font-weight: 800; line-height: 1.05;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 24vw;
  }
  .brand-sub {
    font-size: clamp(10px, 1.35vh, 18px); color: var(--cyan); font-weight: 700;
    letter-spacing: 0.05em; text-transform: uppercase;
  }

  .top-center { flex: 1; display: flex; justify-content: center; min-width: 0; }
  .cat-pill {
    background: linear-gradient(135deg, rgba(34,211,238,0.2), rgba(59,130,246,0.2));
    border: 1px solid rgba(34,211,238,0.55); color: #e0f2fe;
    padding: 0.7vh 1.6vw; border-radius: 999px;
    font-size: clamp(13px, 2.1vh, 28px); font-weight: 800;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 38vw;
  }

  .top-right { display: flex; align-items: center; gap: 0.8vw; white-space: nowrap; }
  .info-chip {
    background: rgba(15, 27, 51, 0.9);
    border: 1px solid rgba(148, 163, 184, 0.3);
    color: #e2e8f0;
    padding: 0.6vh 0.9vw; border-radius: 999px;
    font-size: clamp(11px, 1.6vh, 20px); font-weight: 700;
  }
  .info-chip.bcv { border-color: rgba(245, 158, 11, 0.55); color: #fde68a; background: rgba(245, 158, 11, 0.14); }
  .info-chip.weather { border-color: rgba(34, 211, 238, 0.45); color: #bae6fd; }
  .slide-counter {
    font-size: clamp(11px, 1.65vh, 21px); color: var(--muted); font-weight: 700;
    font-variant-numeric: tabular-nums; min-width: 6ch; text-align: right;
  }

  /* Stage */
  .stage {
    flex: 1; display: flex; align-items: center; justify-content: center;
    padding: 2.2vh 2.4vw 2.8vh; position: relative; overflow: hidden;
  }
  .slide {
    width: 100%; height: 100%; display: flex; align-items: stretch; justify-content: center;
    animation: fadeSlide 0.5s ease-out;
  }
  @keyframes fadeSlide {
    from { opacity: 0; transform: translateY(8px) scale(0.994); }
    to   { opacity: 1; transform: translateY(0) scale(1); }
  }

  /* Cover */
  .cover-slide {
    width: 100%; height: 100%;
    display: flex; flex-direction: column; align-items: center; justify-content: center;
    text-align: center; gap: 2.4vh;
    background: radial-gradient(circle at 50% 35%, rgba(34,211,238,0.14), rgba(15,27,51,0.55) 60%, transparent 100%);
    border: 1px solid var(--surface-border); border-radius: 26px; padding: 3.5vh 4vw;
  }
  .cover-logo {
    width: 14vh; height: 14vh; border-radius: 50%; object-fit: cover;
    border: 4px solid var(--cyan); box-shadow: 0 0 36px rgba(34,211,238,0.35); background: #fff;
  }
  .cover-kicker { color: var(--cyan); font-size: clamp(14px, 2.2vh, 28px); font-weight: 800; letter-spacing: 0.16em; text-transform: uppercase; }
  .cover-title {
    font-size: clamp(32px, 7.2vh, 92px); font-weight: 900; line-height: 1.05;
    background: linear-gradient(90deg, #ffffff 0%, #bae6fd 55%, #22d3ee 100%);
    -webkit-background-clip: text; -webkit-text-fill-color: transparent;
  }
  .cover-sub { font-size: clamp(16px, 2.7vh, 34px); color: #cbd5e1; max-width: 72vw; line-height: 1.35; }
  .cover-stats { display: flex; flex-wrap: wrap; gap: 1.2vw; justify-content: center; }
  .stat-chip {
    background: rgba(15, 27, 51, 0.9); border: 1px solid var(--surface-border);
    padding: 1.1vh 1.8vw; border-radius: 16px; font-size: clamp(14px, 2.2vh, 28px); font-weight: 700;
  }
  .stat-chip strong { color: var(--cyan); }
  .cover-cta {
    background: linear-gradient(135deg, rgba(245,158,11,0.22), rgba(234,88,12,0.18));
    border: 2px solid rgba(245,158,11,0.7); color: #fef3c7;
    padding: 1.4vh 2.6vw; border-radius: 16px; font-size: clamp(16px, 2.5vh, 32px); font-weight: 800;
  }
  .cover-url { font-size: clamp(15px, 2.2vh, 28px); color: var(--cyan); font-weight: 700; }

  /* 3-card Grid */
  .grid-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 2vw; width: 100%; height: 100%; }
  .grid-3.cols-2 { grid-template-columns: repeat(2, minmax(0, 1fr)); max-width: 72vw; margin: 0 auto; }
  .grid-3.cols-1 { grid-template-columns: minmax(0, 1fr); max-width: 44vw; margin: 0 auto; }

  .card {
    background: var(--surface); border: 1px solid var(--surface-border);
    border-radius: 24px; overflow: hidden; display: flex; flex-direction: column;
    box-shadow: 0 16px 40px rgba(0,0,0,0.42); min-height: 0;
  }
  .card-img-stage {
    background: #fff; flex: 1 1 54%; min-height: 0;
    display: flex; align-items: center; justify-content: center; padding: 1.8vh 1.4vw; position: relative;
  }
  .card-img-stage img { max-width: 100%; max-height: 100%; object-fit: contain; display: block; }
  .sku-tag {
    position: absolute; top: 1.1vh; left: 0.9vw;
    background: rgba(15,23,42,0.85); color: #e2e8f0;
    font-size: clamp(10px, 1.4vh, 18px); font-weight: 700;
    padding: 0.35vh 0.7vw; border-radius: 8px;
  }
  .card-body { flex: 0 0 auto; padding: 1.8vh 1.6vw 2vh; display: flex; flex-direction: column; gap: 1vh; }
  .card-cat {
    color: var(--cyan); font-size: clamp(11px, 1.55vh, 20px); font-weight: 800;
    text-transform: uppercase; letter-spacing: 0.05em; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .card-title {
    font-size: clamp(16px, 2.5vh, 32px); font-weight: 800; line-height: 1.2; color: #fff;
    display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; min-height: 2.4em;
  }
  .card-footer {
    display: flex; align-items: center; justify-content: space-between; gap: 0.8vw;
    padding-top: 0.8vh; border-top: 1px solid rgba(148,163,184,0.18);
  }
  .price-wrap { display: flex; flex-direction: column; }
  .price { font-size: clamp(22px, 3.8vh, 48px); font-weight: 900; color: #fff; line-height: 1.05; font-variant-numeric: tabular-nums; }
  .price-bs { font-size: clamp(11px, 1.55vh, 20px); color: #94a3b8; font-weight: 700; margin-top: 0.2vh; }
  .price-hidden .price-wrap, .price-hidden .spotlight-price-wrap { display: none; }

  .badge {
    display: inline-flex; align-items: center; padding: 0.65vh 0.9vw; border-radius: 12px;
    font-size: clamp(11px, 1.5vh, 19px); font-weight: 800; line-height: 1.15; text-align: center;
  }
  .badge-order { background: var(--amber-bg); border: 1px solid rgba(245,158,11,0.65); color: #fde68a; }
  .badge-stock { background: rgba(16,185,129,0.18); border: 1px solid rgba(16,185,129,0.65); color: #a7f3d0; }

  /* 1-product spotlight */
  .spotlight {
    display: grid; grid-template-columns: 1.05fr 1fr; gap: 2.8vw;
    width: 100%; height: 100%; background: var(--surface);
    border: 1px solid var(--surface-border); border-radius: 28px; overflow: hidden;
  }
  .spotlight-img { background: #fff; display: flex; align-items: center; justify-content: center; padding: 3.5vh 2.5vw; position: relative; }
  .spotlight-img img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .spotlight-info { padding: 4vh 3vw 4vh 0.5vw; display: flex; flex-direction: column; justify-content: center; gap: 2.2vh; }
  .spotlight-cat { color: var(--cyan); font-size: clamp(15px, 2.2vh, 28px); font-weight: 800; text-transform: uppercase; letter-spacing: 0.06em; }
  .spotlight-title { font-size: clamp(26px, 4.8vh, 62px); font-weight: 900; line-height: 1.12; }
  .spotlight-desc { font-size: clamp(15px, 2.2vh, 28px); color: #cbd5e1; line-height: 1.4; }
  .spotlight-price { font-size: clamp(34px, 6.8vh, 84px); font-weight: 900; color: var(--cyan); line-height: 1.05; }
  .spotlight-bs { font-size: clamp(16px, 2.4vh, 30px); color: #fde68a; font-weight: 700; margin-top: 0.4vh; }

  /* Interlude card */
  .interlude-card {
    display: grid; grid-template-columns: 1.04fr 1fr; gap: 2.6vw;
    width: 100%; height: 100%; border-radius: 28px;
    border: 2px solid var(--il-accent, #22d3ee); background: var(--il-bg, #0d213b);
    padding: 3vh 2.5vw; align-items: center; box-shadow: 0 22px 55px rgba(0,0,0,0.52);
  }
  .interlude-card.flip .il-media { order: 2; }
  .interlude-card.flip .il-content { order: 1; }
  .il-media {
    width: 100%; height: 100%; max-height: 68vh; border-radius: 20px; overflow: hidden;
    border: 2px solid var(--il-accent, #22d3ee); background: #050b16;
  }
  .il-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .il-content { display: flex; flex-direction: column; justify-content: center; gap: 2vh; padding: 0.5vh 0.6vw; }
  .il-tag {
    align-self: flex-start; padding: 0.8vh 1.4vw; border-radius: 999px;
    font-size: clamp(12px, 1.7vh, 22px); font-weight: 800; letter-spacing: 0.04em;
    border: 1px solid var(--il-accent, #22d3ee); background: var(--il-tag-bg, #083344); color: #f8fafc;
  }
  .il-title { font-size: clamp(24px, 4.5vh, 58px); font-weight: 900; line-height: 1.12; color: #fff; }
  .il-divider { width: 6.5vw; height: 5px; border-radius: 999px; background: var(--il-accent, #22d3ee); }
  .il-body { font-size: clamp(16px, 2.45vh, 31px); line-height: 1.4; color: #e2e8f0; white-space: pre-line; }
  .il-weather-box {
    display: inline-flex; align-items: center; gap: 0.8vw; align-self: flex-start;
    padding: 0.8vh 1.4vw; border-radius: 14px;
    background: rgba(15,23,42,0.75); border: 1px solid rgba(34,211,238,0.5);
    font-size: clamp(14px, 2vh, 25px); font-weight: 800; color: #bae6fd;
  }
  .il-cta {
    margin-top: 0.4vh; padding: 1.3vh 1.6vw; border-radius: 15px;
    font-size: clamp(14px, 2vh, 25px); font-weight: 800; text-align: center;
    background: var(--il-cta-bg, #3b270b); border: 1.5px solid var(--il-cta-line, #f59e0b); color: var(--il-cta-fg, #fef3c7);
  }

  /* Bottom bar + progress */
  .bottombar {
    display: flex; align-items: center; justify-content: space-between;
    padding: 1vh 2.4vw 1.4vh; background: rgba(7,13,26,0.86);
    border-top: 1px solid var(--surface-border);
    font-size: clamp(12px, 1.65vh, 21px); color: #cbd5e1; z-index: 10;
  }
  .bottom-cta strong { color: #fde68a; }
  .bottom-url { color: var(--cyan); font-weight: 800; }

  .progress-track { position: fixed; left: 0; right: 0; bottom: 0; height: 6px; background: rgba(255,255,255,0.1); z-index: 30; }
  .progress-fill { height: 100%; width: 0%; background: linear-gradient(90deg, var(--cyan), #38bdf8, var(--amber)); }

  /* Floating auto-hide controls */
  .controls {
    position: fixed; right: 2vw; bottom: 7.2vh; display: flex; gap: 8px;
    padding: 8px 10px; border-radius: 14px;
    background: rgba(7,13,26,0.92); border: 1px solid rgba(34,211,238,0.45);
    z-index: 40; transition: opacity 0.35s ease, transform 0.35s ease;
  }
  .controls.hidden { opacity: 0; pointer-events: none; transform: translateY(10px); }
  .ctrl-btn {
    background: rgba(30,41,59,0.95); color: #f8fafc;
    border: 1px solid rgba(148,163,184,0.35); border-radius: 9px;
    padding: 7px 13px; font-size: 14px; font-weight: 700; cursor: pointer;
  }
  .ctrl-btn:hover, .ctrl-btn.active { background: var(--cyan); color: #04101f; border-color: var(--cyan); }

  /* Live Mode (Full & L-Bar) */
  .live-pill {
    display: inline-flex; align-items: center; gap: 0.55vw;
    background: rgba(220, 38, 38, 0.24); border: 1.5px solid #ef4444; color: #fecaca;
    padding: 0.65vh 1.3vw; border-radius: 999px;
    font-size: clamp(13px, 2vh, 26px); font-weight: 900; letter-spacing: 0.05em;
  }
  .live-dot {
    width: 1.3vh; height: 1.3vh; border-radius: 50%; background: #ef4444;
    box-shadow: 0 0 12px #ef4444; animation: livePulse 1.2s infinite;
  }
  @keyframes livePulse { 0%,100% { opacity: 1; transform: scale(1); } 50% { opacity: 0.35; transform: scale(0.8); } }

  .live-stage {
    width: 100%; height: 100%; display: grid; gap: 1.6vw; min-height: 0;
  }
  .live-stage.layout-lbar { grid-template-columns: 3fr 1fr; }
  .live-stage.layout-fullscreen { grid-template-columns: 1fr; }

  .live-player-wrap {
    position: relative; width: 100%; height: 100%;
    background: #000; border-radius: 22px; overflow: hidden;
    border: 2px solid rgba(239, 68, 68, 0.55); box-shadow: 0 20px 50px rgba(0,0,0,0.55);
    display: flex; align-items: center; justify-content: center;
  }
  .live-player-wrap video, .live-player-wrap iframe {
    width: 100%; height: 100%; border: 0; background: #000; object-fit: contain; display: block;
  }
  .live-status-overlay {
    position: absolute; inset: 0; display: flex; flex-direction: column;
    align-items: center; justify-content: center; gap: 1.6vh;
    background: rgba(7, 13, 26, 0.86); text-align: center; padding: 3vh 3vw;
    z-index: 5;
  }
  .live-status-overlay.hidden { display: none; }
  .live-audio-btn {
    position: absolute; left: 1.4vw; bottom: 1.8vh; z-index: 8;
    background: rgba(7, 13, 26, 0.88); color: #fff;
    border: 1.5px solid var(--cyan); border-radius: 999px;
    padding: 0.9vh 1.4vw; font-size: clamp(13px, 1.8vh, 22px); font-weight: 800;
    cursor: pointer; box-shadow: 0 8px 24px rgba(0,0,0,0.5);
  }
  .live-audio-btn.hidden { display: none; }

  .live-sidebar {
    background: var(--surface); border: 1px solid var(--surface-border);
    border-radius: 22px; overflow: hidden; display: flex; flex-direction: column; min-height: 0;
    box-shadow: 0 16px 40px rgba(0,0,0,0.42);
  }
  .live-side-head {
    padding: 1.2vh 1.2vw; background: rgba(7, 13, 26, 0.82);
    border-bottom: 1px solid var(--surface-border);
    font-size: clamp(11px, 1.55vh, 19px); font-weight: 800; color: var(--cyan);
    text-transform: uppercase; letter-spacing: 0.06em; text-align: center;
  }
  .live-side-img {
    background: #fff; flex: 1 1 50%; min-height: 0;
    display: flex; align-items: center; justify-content: center; padding: 1.4vh 1vw; position: relative;
  }
  .live-side-img img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .live-side-body { padding: 1.5vh 1.2vw 1.8vh; display: flex; flex-direction: column; gap: 0.9vh; }
  .live-side-title {
    font-size: clamp(14px, 2.05vh, 25px); font-weight: 800; line-height: 1.2; color: #fff;
    display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
  }
  .live-side-price { font-size: clamp(20px, 3.3vh, 40px); font-weight: 900; color: var(--cyan); line-height: 1.05; }
</style>
<script src="https://cdn.jsdelivr.net/npm/hls.js@1.5.18/dist/hls.min.js" defer></script>
</head>
<body>
<div class="app" id="app">
  <header class="topbar">
    <div class="brand">
      <img class="brand-logo" id="brandLogo" src="{{ $initialPayload['logo_url'] }}" alt="Logo">
      <div>
        <div class="brand-title" id="brandKicker">{{ $initialPayload['config']['kicker'] }}</div>
        <div class="brand-sub" id="brandDate">{{ $initialPayload['date_label'] }}</div>
      </div>
    </div>
    <div class="top-center">
      <div class="cat-pill" id="topCat">{{ $initialPayload['config']['title'] }}</div>
    </div>
    <div class="top-right">
      <div class="info-chip weather" id="weatherChip" style="display:none;"></div>
      <div class="info-chip bcv" id="bcvChip" style="display:none;"></div>
      <div class="info-chip" id="clockChip">--:--</div>
      <div class="slide-counter" id="slideCounter">1 / 1</div>
    </div>
  </header>

  <main class="stage" id="stage"></main>

  <footer class="bottombar">
    <div class="bottom-cta" id="footerCta">{{ $initialPayload['config']['footer_cta'] }}</div>
    <div class="bottom-url" id="footerUrl">{{ $initialPayload['catalog_url'] }}</div>
  </footer>

  <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>

  <div class="controls" id="controls">
    <button class="ctrl-btn" id="btnPrev" title="Anterior (←)">◀</button>
    <button class="ctrl-btn active" id="btnPlay" title="Pausar/Reanudar (OK / Espacio)">⏸ Pausa</button>
    <button class="ctrl-btn" id="btnNext" title="Siguiente (→)">▶</button>
    <button class="ctrl-btn" id="btnRefresh" title="Actualizar ahora">↻ Sync</button>
    <button class="ctrl-btn" id="btnFS" title="Pantalla completa (F)">⛶ TV</button>
  </div>
</div>

<script>
const DATA_URL = @json($dataUrl);
const CACHE_KEY = 'geme_tv_display_payload_v1';
const WEATHER_CACHE_KEY = 'geme_tv_weather_v1';

const THEME_STYLES = {
  geme:   { accent: '#22d3ee', bg: '#0d213b', tagBg: '#083344', ctaBg: '#3b270b', ctaLine: '#f59e0b', ctaFg: '#fef3c7' },
  humor:  { accent: '#f59e0b', bg: '#1a1936', tagBg: '#451a03', ctaBg: '#13294b', ctaLine: '#22d3ee', ctaFg: '#e0f2fe' },
  zuata:  { accent: '#10b981', bg: '#0d2b23', tagBg: '#064e3b', ctaBg: '#0b3b2e', ctaLine: '#34d399', ctaFg: '#ecfdf5' },
  ia:     { accent: '#38bdf8', bg: '#141b3d', tagBg: '#172554', ctaBg: '#2e1065', ctaLine: '#a855f7', ctaFg: '#f3e8ff' },
  daily:  { accent: '#38bdf8', bg: '#0f2544', tagBg: '#0c4a6e', ctaBg: '#164e63', ctaLine: '#22d3ee', ctaFg: '#ecfeff' },
  notice: { accent: '#f43f5e', bg: '#2b1025', tagBg: '#881337', ctaBg: '#451a03', ctaLine: '#f59e0b', ctaFg: '#fef3c7' },
};

let payload = @json($initialPayload);
try { localStorage.setItem(CACHE_KEY, JSON.stringify(payload)); } catch (_) {}

let weatherInfo = null;
let slides = [];
let idx = 0;
let playing = true;
let timer = null;
let rafId = null;
let slideStart = 0;
let hideCtrlTimer = null;
let pendingPayload = null;

// Live mode state
let liveActiveKey = null;
let hlsInstance = null;
let liveRetryTimer = null;
let liveSideTimer = null;
let liveSideIdx = 0;

const appEl = document.getElementById('app');
const stageEl = document.getElementById('stage');
const topCatEl = document.getElementById('topCat');
const counterEl = document.getElementById('slideCounter');
const progressEl = document.getElementById('progressFill');
const controlsEl = document.getElementById('controls');
const btnPlay = document.getElementById('btnPlay');
const weatherChip = document.getElementById('weatherChip');
const bcvChip = document.getElementById('bcvChip');
const clockChip = document.getElementById('clockChip');

function esc(str) {
  return String(str ?? '').replace(/[&<>"']/g, s => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[s]));
}

function fmtUsd(val) {
  return '$' + Number(val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function fmtBs(val) {
  return 'Bs. ' + Number(val || 0).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function weatherCodeLabel(code) {
  if (code === 0) return ['☀', 'Despejado'];
  if (code <= 2) return ['⛅', 'Parcialmente nublado'];
  if (code === 3) return ['☁', 'Nublado'];
  if (code <= 48) return ['🌫', 'Neblina'];
  if (code <= 67) return ['🌧', 'Lluvia'];
  if (code <= 82) return ['🌦', 'Chubascos'];
  return ['⛈', 'Tormenta'];
}

function updateClock() {
  const now = new Date();
  clockChip.textContent = now.toLocaleTimeString('es-VE', { hour: 'numeric', minute: '2-digit', hour12: true });
}

async function fetchWeather() {
  if (!payload?.weather?.enabled) {
    weatherChip.style.display = 'none';
    return;
  }
  try {
    const cached = JSON.parse(localStorage.getItem(WEATHER_CACHE_KEY) || 'null');
    if (cached && (Date.now() - cached.ts) < 25 * 60 * 1000 && cached.label === payload.weather.label) {
      weatherInfo = cached;
      renderWeatherChip();
      return;
    }
  } catch (_) {}

  try {
    const url = `https://api.open-meteo.com/v1/forecast?latitude=${encodeURIComponent(payload.weather.lat)}&longitude=${encodeURIComponent(payload.weather.lon)}&current=temperature_2m,weather_code&timezone=America/Caracas`;
    const res = await fetch(url, { cache: 'no-store' });
    if (!res.ok) return;
    const data = await res.json();
    const cur = data?.current;
    if (!cur || typeof cur.temperature_2m !== 'number') return;
    const [icon, desc] = weatherCodeLabel(Number(cur.weather_code || 0));
    weatherInfo = {
      ts: Date.now(),
      temp: Math.round(cur.temperature_2m),
      icon,
      desc,
      label: payload.weather.label,
    };
    try { localStorage.setItem(WEATHER_CACHE_KEY, JSON.stringify(weatherInfo)); } catch (_) {}
    renderWeatherChip();
  } catch (_) {
    // Sin conexión externa: mantiene el último clima cacheado si existe
  }
}

function renderWeatherChip() {
  if (!weatherInfo || !payload?.weather?.enabled) {
    weatherChip.style.display = 'none';
    return;
  }
  weatherChip.textContent = `${weatherInfo.icon} ${weatherInfo.temp}°C ${weatherInfo.label.split(',')[0]}`;
  weatherChip.style.display = '';
}

function applyHeaderAndConfig() {
  const cfg = payload.config || {};
  document.getElementById('brandLogo').src = payload.logo_url || '';
  document.getElementById('brandKicker').textContent = cfg.kicker || 'GEME';
  document.getElementById('brandDate').textContent = payload.date_label || '';
  document.getElementById('footerCta').textContent = cfg.footer_cta || '';
  document.getElementById('footerUrl').textContent = payload.catalog_url || '';
  appEl.classList.toggle('price-hidden', cfg.show_prices === false);

  if (cfg.show_bcv_bar && payload.bcv_rate) {
    bcvChip.textContent = `BCV: Bs. ${Number(payload.bcv_rate).toLocaleString('es-VE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    bcvChip.style.display = '';
  } else {
    bcvChip.style.display = 'none';
  }
}

function buildSlides() {
  applyHeaderAndConfig();
  const cfg = payload.config || {};
  const products = Array.isArray(payload.products) ? payload.products : [];
  const interludes = (cfg.interludes_enabled !== false && Array.isArray(payload.interludes)) ? payload.interludes : [];
  const step = cfg.mode === 1 ? 1 : 3;
  const every = Math.max(2, Number(cfg.interlude_every) || 7);

  const productSlides = [];
  const grouped = new Map();
  for (const p of products) {
    const key = p.subcategory || 'General';
    if (!grouped.has(key)) grouped.set(key, []);
    grouped.get(key).push(p);
  }
  for (const [catName, list] of grouped.entries()) {
    for (let i = 0; i < list.length; i += step) {
      productSlides.push({ type: step === 1 ? 'single' : 'grid', cat: catName, items: list.slice(i, i + step) });
    }
  }

  const out = [{
    type: 'cover',
    cat: cfg.title || 'Catálogo',
    count: products.length,
    cats: grouped.size,
  }];

  let ilCursor = 0;
  // Si hay avisos personalizados o tema del día y pocos productos, garantiza mostrarlos
  for (let i = 0; i < productSlides.length; i++) {
    out.push(productSlides[i]);
    if (interludes.length > 0 && ((i + 1) % every === 0) && i < productSlides.length - 1) {
      const il = interludes[ilCursor % interludes.length];
      out.push({ type: 'interlude', cat: il.tag, item: il });
      ilCursor++;
    }
  }
  if (productSlides.length === 0 && interludes.length > 0) {
    for (const il of interludes) {
      out.push({ type: 'interlude', cat: il.tag, item: il });
    }
  }

  slides = out;
  if (idx >= slides.length) idx = 0;
}

function preloadSlide(slideIndex) {
  const s = slides[(slideIndex + slides.length) % slides.length];
  if (!s) return;
  if (s.type === 'interlude' && s.item?.image) {
    const im = new Image(); im.src = s.item.image;
  } else if (s.items) {
    s.items.forEach(p => { if (p.image) { const im = new Image(); im.src = p.image; } });
  }
}

function isLiveOn(p) {
  return Boolean(p && p.live && p.live.enabled && p.live.embed_url);
}

function liveSignature(p) {
  if (!isLiveOn(p)) return '';
  const l = p.live;
  return [l.embed_url, l.type, l.layout, l.title, l.subtitle, l.muted ? '1' : '0'].join('|');
}

function stopLivePlayback() {
  clearTimeout(liveRetryTimer);
  clearInterval(liveSideTimer);
  if (hlsInstance) {
    try { hlsInstance.destroy(); } catch (_) {}
    hlsInstance = null;
  }
  liveActiveKey = null;
}

function renderLiveSidebarCard() {
  const box = document.getElementById('liveSideContent');
  if (!box) return;
  const products = Array.isArray(payload.products) ? payload.products : [];
  if (!products.length) {
    box.innerHTML = `<div style="padding:2vh 1.2vw;color:#cbd5e1;font-size:16px;">${esc(payload.config?.subtitle || '')}</div>`;
    return;
  }
  const p = products[liveSideIdx % products.length];
  liveSideIdx = (liveSideIdx + 1) % products.length;
  const cfg = payload.config || {};
  const badgeCls = p.in_stock ? 'badge badge-stock' : 'badge badge-order';
  const badgeTxt = p.in_stock ? 'Disponible en tienda' : 'Bajo pedido · Pregunta';
  const bsHtml = (cfg.show_prices && cfg.show_bs && p.price_bs) ? `<div class="price-bs">${esc(fmtBs(p.price_bs))}</div>` : '';
  const priceHtml = cfg.show_prices ? `<div class="live-side-price">${esc(fmtUsd(p.price_usd))}</div>${bsHtml}` : '';
  box.innerHTML = `
    <div class="live-side-img">
      ${p.id ? `<div class="sku-tag">${esc(p.id)}</div>` : ''}
      <img src="${esc(p.image)}" alt="${esc(p.title)}">
    </div>
    <div class="live-side-body">
      <div class="card-cat">${esc(p.subcategory)}</div>
      <div class="live-side-title">${esc(p.title)}</div>
      ${priceHtml}
      <div class="${badgeCls}" style="align-self:flex-start;">${badgeTxt}</div>
    </div>`;
}

function attachHlsStream(videoEl, url, overlayEl, statusTextEl) {
  clearTimeout(liveRetryTimer);
  if (hlsInstance) {
    try { hlsInstance.destroy(); } catch (_) {}
    hlsInstance = null;
  }

  const showWaiting = (msg) => {
    if (statusTextEl) statusTextEl.textContent = msg;
    if (overlayEl) overlayEl.classList.remove('hidden');
  };
  const hideWaiting = () => {
    if (overlayEl) overlayEl.classList.add('hidden');
  };

  videoEl.addEventListener('playing', hideWaiting);

  if (window.Hls && window.Hls.isSupported()) {
    hlsInstance = new window.Hls({
      lowLatencyMode: true,
      backBufferLength: 30,
      liveSyncDurationCount: 2,
      enableWorker: true,
    });
    hlsInstance.loadSource(url);
    hlsInstance.attachMedia(videoEl);
    hlsInstance.on(window.Hls.Events.MANIFEST_PARSED, () => {
      videoEl.play().catch(() => {});
    });
    hlsInstance.on(window.Hls.Events.ERROR, (_, data) => {
      if (data.fatal) {
        showWaiting('Conectando señal en vivo… reintentando automáticamente');
        try { hlsInstance.destroy(); } catch (_) {}
        hlsInstance = null;
        liveRetryTimer = setTimeout(() => {
          if (isLiveOn(payload)) attachHlsStream(videoEl, url, overlayEl, statusTextEl);
        }, 4000);
      }
    });
  } else if (videoEl.canPlayType('application/vnd.apple.mpegurl')) {
    videoEl.src = url;
    videoEl.play().catch(() => {});
    videoEl.onerror = () => {
      showWaiting('Esperando señal en vivo… reintentando');
      liveRetryTimer = setTimeout(() => {
        if (isLiveOn(payload)) attachHlsStream(videoEl, url, overlayEl, statusTextEl);
      }, 4000);
    };
  } else {
    showWaiting('Este navegador no soporta HLS (.m3u8). Usa el enlace WebRTC / iframe.');
  }
}

function enterLiveMode() {
  clearTimeout(timer);
  cancelAnimationFrame(rafId);
  stopLivePlayback();
  applyHeaderAndConfig();

  const live = payload.live;
  liveActiveKey = liveSignature(payload);
  progressEl.style.width = '100%';
  counterEl.textContent = 'LIVE';
  topCatEl.innerHTML = `<span class="live-pill"><span class="live-dot"></span> EN VIVO · ${esc(live.title)}</span>`;
  document.getElementById('footerCta').textContent = live.subtitle || payload.config?.footer_cta || '';

  const isLbar = live.layout !== 'fullscreen';
  const sidebarHtml = isLbar ? `
    <aside class="live-sidebar">
      <div class="live-side-head">Catálogo en tienda</div>
      <div id="liveSideContent" style="display:flex;flex-direction:column;flex:1;min-height:0;"></div>
    </aside>` : '';

  const mediaHtml = live.type === 'iframe'
    ? `<iframe src="${esc(live.embed_url)}" allow="autoplay; fullscreen; encrypted-media; picture-in-picture" allowfullscreen></iframe>`
    : `<video id="liveVideo" autoplay playsinline ${live.muted ? 'muted' : ''} ${live.type === 'video' ? 'loop' : ''}></video>
       <button type="button" class="live-audio-btn" id="liveAudioBtn">${live.muted ? '🔊 Activar audio' : '🔇 Silenciar'}</button>
       <div class="live-status-overlay ${live.type === 'video' ? 'hidden' : ''}" id="liveOverlay">
         <div class="live-pill"><span class="live-dot"></span> EN VIVO</div>
         <div style="font-size:clamp(20px,3.2vh,38px);font-weight:800;">${esc(live.title)}</div>
         <div id="liveStatusText" style="font-size:clamp(14px,2vh,24px);color:#cbd5e1;">Conectando señal en vivo…</div>
       </div>`;

  stageEl.innerHTML = `
    <div class="live-stage ${isLbar ? 'layout-lbar' : 'layout-fullscreen'}">
      <div class="live-player-wrap">${mediaHtml}</div>
      ${sidebarHtml}
    </div>`;

  if (isLbar) {
    renderLiveSidebarCard();
    liveSideTimer = setInterval(renderLiveSidebarCard, 8000);
  }

  const videoEl = document.getElementById('liveVideo');
  const audioBtn = document.getElementById('liveAudioBtn');
  if (videoEl) {
    audioBtn?.addEventListener('click', () => {
      videoEl.muted = !videoEl.muted;
      videoEl.play().catch(() => {});
      audioBtn.textContent = videoEl.muted ? '🔊 Activar audio' : '🔇 Silenciar';
    });

    if (live.type === 'hls') {
      const startHls = () => attachHlsStream(
        videoEl,
        live.embed_url,
        document.getElementById('liveOverlay'),
        document.getElementById('liveStatusText')
      );
      if (window.Hls) startHls();
      else setTimeout(startHls, 600);
    } else if (live.type === 'video') {
      videoEl.src = live.embed_url;
      videoEl.play().catch(() => {});
    }
  }
}

function renderSlide() {
  if (isLiveOn(payload)) {
    if (liveActiveKey !== liveSignature(payload)) enterLiveMode();
    return;
  }
  if (liveActiveKey) stopLivePlayback();
  if (!slides.length) return;
  const s = slides[idx];
  const cfg = payload.config || {};
  topCatEl.textContent = s.cat || cfg.title || '';
  counterEl.textContent = `${idx + 1} / ${slides.length}`;

  if (s.type === 'cover') {
    stageEl.innerHTML = `
      <div class="slide">
        <div class="cover-slide">
          <img class="cover-logo" src="${esc(payload.logo_url)}" alt="Logo">
          <div class="cover-kicker">${esc(cfg.kicker)}</div>
          <h1 class="cover-title">${esc(cfg.title)}</h1>
          ${cfg.subtitle ? `<p class="cover-sub">${esc(cfg.subtitle)}</p>` : ''}
          <div class="cover-stats">
            <div class="stat-chip"><strong>${s.count}</strong> productos</div>
            <div class="stat-chip"><strong>${s.cats}</strong> categorías</div>
            <div class="stat-chip">${esc(payload.date_label)}</div>
          </div>
          <div class="cover-cta">${esc(cfg.footer_cta)}</div>
          <div class="cover-url">${esc(payload.catalog_url)}</div>
        </div>
      </div>`;
  } else if (s.type === 'interlude') {
    const il = s.item;
    const st = THEME_STYLES[il.theme] || THEME_STYLES.geme;
    const weatherHtml = (il.show_weather && weatherInfo)
      ? `<div class="il-weather-box">${esc(weatherInfo.icon)} ${weatherInfo.temp}°C · ${esc(weatherInfo.desc)} en ${esc(weatherInfo.label)}</div>`
      : '';
    stageEl.innerHTML = `
      <div class="slide">
        <div class="interlude-card ${il.flip ? 'flip' : ''}" style="--il-accent:${st.accent};--il-bg:${st.bg};--il-tag-bg:${st.tagBg};--il-cta-bg:${st.ctaBg};--il-cta-line:${st.ctaLine};--il-cta-fg:${st.ctaFg};">
          <div class="il-media"><img src="${esc(il.image)}" alt="${esc(il.title)}"></div>
          <div class="il-content">
            <div class="il-tag">${esc(il.tag)}</div>
            <h2 class="il-title">${esc(il.title)}</h2>
            <div class="il-divider"></div>
            <p class="il-body">${esc(il.body)}</p>
            ${weatherHtml}
            <div class="il-cta">${esc(il.cta)}</div>
          </div>
        </div>
      </div>`;
  } else if (s.type === 'single') {
    const p = s.items[0];
    const badgeCls = p.in_stock ? 'badge badge-stock' : 'badge badge-order';
    const badgeTxt = p.in_stock ? '✓ Disponible en tienda' : '★ Disponible bajo pedido · Consulta al vendedor';
    const bsHtml = (cfg.show_bs && p.price_bs) ? `<div class="spotlight-bs">${esc(fmtBs(p.price_bs))} (BCV)</div>` : '';
    stageEl.innerHTML = `
      <div class="slide">
        <div class="spotlight">
          <div class="spotlight-img">
            ${p.id ? `<div class="sku-tag">COD: ${esc(p.id)}</div>` : ''}
            <img src="${esc(p.image)}" alt="${esc(p.title)}">
          </div>
          <div class="spotlight-info">
            <div class="spotlight-cat">${esc(p.subcategory)}</div>
            <h2 class="spotlight-title">${esc(p.title)}</h2>
            ${p.description ? `<p class="spotlight-desc">${esc(p.description)}</p>` : ''}
            <div class="spotlight-price-wrap">
              <div class="spotlight-price">${esc(fmtUsd(p.price_usd))}</div>
              ${bsHtml}
            </div>
            <div class="${badgeCls}" style="align-self:flex-start;padding:1.2vh 1.8vw;font-size:clamp(15px,2.2vh,28px);">${badgeTxt}</div>
          </div>
        </div>
      </div>`;
  } else {
    const colsCls = s.items.length === 1 ? 'cols-1' : (s.items.length === 2 ? 'cols-2' : '');
    const cards = s.items.map(p => {
      const badgeCls = p.in_stock ? 'badge badge-stock' : 'badge badge-order';
      const badgeTxt = p.in_stock ? 'En tienda' : 'Bajo pedido · Pregunta';
      const bsHtml = (cfg.show_bs && p.price_bs) ? `<div class="price-bs">${esc(fmtBs(p.price_bs))}</div>` : '';
      return `
        <article class="card">
          <div class="card-img-stage">
            ${p.id ? `<div class="sku-tag">${esc(p.id)}</div>` : ''}
            <img src="${esc(p.image)}" alt="${esc(p.title)}">
          </div>
          <div class="card-body">
            <div>
              <div class="card-cat">${esc(p.subcategory)}</div>
              <h2 class="card-title">${esc(p.title)}</h2>
            </div>
            <div class="card-footer">
              <div class="price-wrap">
                <div class="price">${esc(fmtUsd(p.price_usd))}</div>
                ${bsHtml}
              </div>
              <div class="${badgeCls}">${badgeTxt}</div>
            </div>
          </div>
        </article>`;
    }).join('');
    stageEl.innerHTML = `<div class="slide"><div class="grid-3 ${colsCls}">${cards}</div></div>`;
  }

  preloadSlide(idx + 1);
  restartTimer();
}

function restartTimer() {
  clearTimeout(timer);
  cancelAnimationFrame(rafId);
  progressEl.style.width = '0%';
  if (!playing) return;

  const baseSec = Math.max(4, Number(payload?.config?.seconds) || 7);
  const durationMs = (slides[idx]?.type === 'interlude' ? baseSec + 2 : baseSec) * 1000;
  slideStart = performance.now();

  function tick(now) {
    if (!playing) return;
    const pct = Math.min(100, ((now - slideStart) / durationMs) * 100);
    progressEl.style.width = pct + '%';
    if (pct < 100) rafId = requestAnimationFrame(tick);
  }
  rafId = requestAnimationFrame(tick);

  timer = setTimeout(() => {
    const nextIdx = (idx + 1) % slides.length;
    if (nextIdx === 0 && pendingPayload) {
      payload = pendingPayload;
      pendingPayload = null;
      buildSlides();
      fetchWeather();
    }
    idx = nextIdx;
    renderSlide();
  }, durationMs);
}

async function syncFromServer(applyImmediately = false) {
  try {
    const res = await fetch(DATA_URL, { cache: 'no-store' });
    if (!res.ok) return;
    const fresh = await res.json();
    if (!fresh || !fresh.config) return;
    try { localStorage.setItem(CACHE_KEY, JSON.stringify(fresh)); } catch (_) {}

    const dateChanged = fresh.date_key !== payload.date_key;
    const liveChanged = liveSignature(fresh) !== liveSignature(payload);

    if (applyImmediately || dateChanged || liveChanged) {
      payload = fresh;
      pendingPayload = null;
      buildSlides();
      renderSlide();
      fetchWeather();
    } else {
      pendingPayload = fresh;
    }
  } catch (_) {
    // Offline: sigue con el payload en memoria / caché sin interrumpir el TV
  }
}

function go(delta) {
  idx = (idx + delta + slides.length) % slides.length;
  renderSlide();
}

function togglePlay() {
  playing = !playing;
  btnPlay.textContent = playing ? '⏸ Pausa' : '▶ Reanudar';
  btnPlay.classList.toggle('active', playing);
  restartTimer();
}

function toggleFullscreen() {
  if (!document.fullscreenElement) {
    document.documentElement.requestFullscreen?.().catch(() => {});
  } else {
    document.exitFullscreen?.().catch(() => {});
  }
}

function showControlsTemporarily() {
  controlsEl.classList.remove('hidden');
  document.body.classList.remove('cursor-hidden');
  clearTimeout(hideCtrlTimer);
  hideCtrlTimer = setTimeout(() => {
    controlsEl.classList.add('hidden');
    document.body.classList.add('cursor-hidden');
  }, 3500);
}

async function requestWakeLock() {
  try {
    if ('wakeLock' in navigator) {
      await navigator.wakeLock.request('screen');
    }
  } catch (_) {}
}

document.getElementById('btnPrev').addEventListener('click', () => go(-1));
document.getElementById('btnNext').addEventListener('click', () => go(1));
btnPlay.addEventListener('click', togglePlay);
document.getElementById('btnRefresh').addEventListener('click', () => syncFromServer(true));
document.getElementById('btnFS').addEventListener('click', toggleFullscreen);

window.addEventListener('mousemove', showControlsTemporarily);
window.addEventListener('touchstart', showControlsTemporarily);
window.addEventListener('keydown', (e) => {
  showControlsTemporarily();
  if (isLiveOn(payload)) {
    if (e.key === ' ' || e.key === 'Enter' || e.key === 'a' || e.key === 'A' || e.key === 'm' || e.key === 'M') {
      e.preventDefault();
      document.getElementById('liveAudioBtn')?.click();
    } else if (e.key === 'f' || e.key === 'F') {
      toggleFullscreen();
    }
    return;
  }
  if (e.key === 'ArrowRight') go(1);
  else if (e.key === 'ArrowLeft') go(-1);
  else if (e.key === ' ' || e.key === 'Enter') { e.preventDefault(); togglePlay(); }
  else if (e.key === 'f' || e.key === 'F') toggleFullscreen();
});
document.addEventListener('visibilitychange', () => {
  if (document.visibilityState === 'visible') requestWakeLock();
});

updateClock();
setInterval(updateClock, 15000);
setInterval(() => syncFromServer(false), 30 * 1000);
setInterval(fetchWeather, 30 * 60 * 1000);

buildSlides();
renderSlide();
fetchWeather();
requestWakeLock();
showControlsTemporarily();
</script>
</body>
</html>
