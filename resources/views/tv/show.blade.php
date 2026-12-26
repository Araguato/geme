<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>{{ $initialPayload['config']['title'] ?? 'Pantalla Smart TV' }} — GEME</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  html, body {
    width: 100%; height: 100%;
    overflow: hidden;
    background: #0b1426;
    background: radial-gradient(circle at 15% 10%, #162a52 0%, #0f1b33 45%, #070d1a 100%);
    color: #f8fafc;
    font-family: 'Segoe UI', Roboto, Arial, Helvetica, sans-serif;
    -webkit-user-select: none;
    user-select: none;
  }
  body.cursor-hidden { cursor: none; }

  .app {
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    width: 100%; height: 100%;
    width: 100vw; height: 100vh;
    position: relative;
  }

  /* Top bar */
  .topbar {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: space-between; justify-content: space-between;
    padding: 1.3vh 2.2vw;
    background: rgba(7, 13, 26, 0.88);
    border-bottom: 1px solid rgba(94, 162, 255, 0.28);
    z-index: 10;
    -webkit-flex-shrink: 0; flex-shrink: 0;
  }
  .brand {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    min-width: 0;
  }
  .brand-logo {
    width: 44px; height: 44px;
    width: 5.2vh; height: 5.2vh;
    border-radius: 50%; object-fit: cover;
    border: 2px solid #22d3ee; background: #fff;
    margin-right: 12px;
    -webkit-flex-shrink: 0; flex-shrink: 0;
  }
  .brand-title {
    font-size: 19px; font-size: 2.3vh;
    font-weight: 800; line-height: 1.08;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 24vw;
  }
  .brand-sub {
    font-size: 12px; font-size: 1.4vh;
    color: #22d3ee; font-weight: 700;
    letter-spacing: 0.05em; text-transform: uppercase;
  }

  .top-center {
    -webkit-flex: 1; flex: 1;
    display: -webkit-flex; display: flex;
    -webkit-justify-content: center; justify-content: center;
    min-width: 0; padding: 0 12px;
  }
  .cat-pill {
    background: rgba(34, 211, 238, 0.18);
    border: 1px solid rgba(34, 211, 238, 0.55); color: #e0f2fe;
    padding: 6px 18px; border-radius: 999px;
    font-size: 18px; font-size: 2.1vh; font-weight: 800;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 38vw;
  }

  .top-right {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    white-space: nowrap;
  }
  .info-chip {
    background: rgba(15, 27, 51, 0.92);
    border: 1px solid rgba(148, 163, 184, 0.35);
    color: #e2e8f0;
    padding: 5px 11px; border-radius: 999px;
    font-size: 14px; font-size: 1.65vh; font-weight: 700;
    margin-left: 8px;
  }
  .info-chip.bcv { border-color: rgba(245, 158, 11, 0.6); color: #fde68a; background: rgba(245, 158, 11, 0.16); }
  .info-chip.weather { border-color: rgba(34, 211, 238, 0.5); color: #bae6fd; }
  .slide-counter {
    font-size: 14px; font-size: 1.7vh; color: #94a3b8; font-weight: 700;
    min-width: 56px; text-align: right; margin-left: 10px;
  }

  /* Stage */
  .stage {
    -webkit-flex: 1; flex: 1;
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    padding: 2vh 2.2vw 2.4vh;
    position: relative; overflow: hidden; min-height: 0;
  }
  .slide {
    width: 100%; height: 100%;
    display: -webkit-flex; display: flex;
    -webkit-align-items: stretch; align-items: stretch;
    -webkit-justify-content: center; justify-content: center;
  }

  /* Cover */
  .cover-slide {
    width: 100%; height: 100%;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    text-align: center;
    background: rgba(15, 27, 51, 0.72);
    border: 1px solid rgba(94, 162, 255, 0.3);
    border-radius: 24px; padding: 3vh 4vw;
  }
  .cover-logo {
    width: 100px; height: 100px;
    width: 13vh; height: 13vh;
    border-radius: 50%; object-fit: cover;
    border: 4px solid #22d3ee; background: #fff;
    margin-bottom: 1.8vh;
  }
  .cover-kicker {
    color: #22d3ee; font-size: 18px; font-size: 2.2vh;
    font-weight: 800; letter-spacing: 0.14em; text-transform: uppercase;
    margin-bottom: 1vh;
  }
  .cover-title {
    font-size: 48px; font-size: 7vh; font-weight: 900; line-height: 1.06;
    color: #ffffff; margin-bottom: 1.5vh;
  }
  .cover-sub {
    font-size: 20px; font-size: 2.6vh; color: #cbd5e1;
    max-width: 74vw; line-height: 1.35; margin-bottom: 2.2vh;
  }
  .cover-stats {
    display: -webkit-flex; display: flex;
    -webkit-flex-wrap: wrap; flex-wrap: wrap;
    -webkit-justify-content: center; justify-content: center;
    margin-bottom: 2.2vh;
  }
  .stat-chip {
    background: rgba(10, 20, 40, 0.92); border: 1px solid rgba(94, 162, 255, 0.3);
    padding: 1vh 1.8vw; border-radius: 14px;
    font-size: 18px; font-size: 2.2vh; font-weight: 700;
    margin: 5px 8px;
  }
  .stat-chip strong { color: #22d3ee; }
  .cover-cta {
    background: rgba(245, 158, 11, 0.2);
    border: 2px solid rgba(245, 158, 11, 0.75); color: #fef3c7;
    padding: 1.3vh 2.5vw; border-radius: 14px;
    font-size: 20px; font-size: 2.5vh; font-weight: 800;
    margin-bottom: 1.6vh;
  }
  .cover-url { font-size: 18px; font-size: 2.2vh; color: #22d3ee; font-weight: 700; }

  /* 3-card Row (Flexbox compatible with ALL Smart TV browsers) */
  .grid-3 {
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: row; flex-direction: row;
    -webkit-justify-content: center; justify-content: center;
    -webkit-align-items: stretch; align-items: stretch;
    width: 100%; height: 100%;
  }
  .card {
    -webkit-flex: 1 1 0; flex: 1 1 0;
    max-width: 32%;
    margin: 0 0.85vw;
    background: rgba(17, 29, 54, 0.92);
    border: 1px solid rgba(94, 162, 255, 0.28);
    border-radius: 22px; overflow: hidden;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    box-shadow: 0 14px 36px rgba(0,0,0,0.42);
    min-height: 0; min-width: 0;
  }
  .grid-3.cols-2 .card { max-width: 44%; }
  .grid-3.cols-1 .card { max-width: 50%; }

  .card-img-stage {
    background: #ffffff;
    -webkit-flex: 1 1 56%; flex: 1 1 56%;
    min-height: 0;
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    padding: 1.6vh 1.2vw; position: relative;
    overflow: hidden;
  }
  .card-img-stage img {
    max-width: 100%; max-height: 100%;
    width: auto; height: auto;
    object-fit: contain; display: block;
  }
  .sku-tag {
    position: absolute; top: 10px; left: 10px;
    background: rgba(15, 23, 42, 0.86); color: #e2e8f0;
    font-size: 12px; font-size: 1.45vh; font-weight: 700;
    padding: 4px 8px; border-radius: 7px;
  }
  .card-body {
    -webkit-flex: 0 0 auto; flex: 0 0 auto;
    padding: 1.6vh 1.4vw 1.8vh;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
  }
  .card-cat {
    color: #22d3ee; font-size: 13px; font-size: 1.55vh; font-weight: 800;
    text-transform: uppercase; letter-spacing: 0.05em;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    margin-bottom: 4px;
  }
  .card-title {
    font-size: 19px; font-size: 2.45vh; font-weight: 800; line-height: 1.22; color: #fff;
    overflow: hidden; height: 2.5em; margin-bottom: 1vh;
  }
  .card-footer {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: space-between; justify-content: space-between;
    padding-top: 0.9vh; border-top: 1px solid rgba(148,163,184,0.2);
  }
  .price-wrap { display: -webkit-flex; display: flex; -webkit-flex-direction: column; flex-direction: column; }
  .price { font-size: 28px; font-size: 3.7vh; font-weight: 900; color: #fff; line-height: 1.05; }
  .price-bs { font-size: 13px; font-size: 1.55vh; color: #94a3b8; font-weight: 700; margin-top: 2px; }
  .price-hidden .price-wrap, .price-hidden .spotlight-price-wrap { display: none; }

  .badge {
    display: inline-block; padding: 6px 10px; border-radius: 10px;
    font-size: 12px; font-size: 1.5vh; font-weight: 800; line-height: 1.15; text-align: center;
  }
  .badge-order { background: rgba(245, 158, 11, 0.18); border: 1px solid rgba(245,158,11,0.7); color: #fde68a; }
  .badge-stock { background: rgba(16, 185, 129, 0.2); border: 1px solid rgba(16,185,129,0.7); color: #a7f3d0; }

  /* 1-product spotlight */
  .spotlight {
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: row; flex-direction: row;
    width: 100%; height: 100%;
    background: rgba(17, 29, 54, 0.92);
    border: 1px solid rgba(94, 162, 255, 0.28);
    border-radius: 26px; overflow: hidden;
  }
  .spotlight-img {
    width: 50%; background: #fff;
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    padding: 3vh 2.5vw; position: relative;
  }
  .spotlight-img img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .spotlight-info {
    width: 50%; padding: 4vh 3vw;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    -webkit-justify-content: center; justify-content: center;
  }
  .spotlight-cat { color: #22d3ee; font-size: 18px; font-size: 2.2vh; font-weight: 800; text-transform: uppercase; margin-bottom: 1.2vh; }
  .spotlight-title { font-size: 36px; font-size: 4.8vh; font-weight: 900; line-height: 1.12; margin-bottom: 1.8vh; }
  .spotlight-desc { font-size: 18px; font-size: 2.2vh; color: #cbd5e1; line-height: 1.4; margin-bottom: 2vh; }
  .spotlight-price { font-size: 50px; font-size: 6.8vh; font-weight: 900; color: #22d3ee; line-height: 1.05; }
  .spotlight-bs { font-size: 20px; font-size: 2.4vh; color: #fde68a; font-weight: 700; margin-top: 4px; margin-bottom: 2vh; }

  /* Interlude card — Outfits distintos a las tarjetas de productos + tipografía grande para TV 32" */
  .interlude-card {
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: row; flex-direction: row;
    -webkit-align-items: center; align-items: center;
    width: 100%; height: 100%; border-radius: 28px;
    border: 4px solid #22d3ee; background: #0d213b;
    padding: 3vh 2.6vw;
    box-shadow: 0 24px 60px rgba(0,0,0,0.62);
    position: relative;
  }
  .interlude-card.flip { -webkit-flex-direction: row-reverse; flex-direction: row-reverse; }
  .il-media {
    width: 45%; height: 100%; max-height: 68vh; border-radius: 20px; overflow: hidden;
    border: 3px solid #22d3ee; background: #050b16;
    -webkit-flex-shrink: 0; flex-shrink: 0;
  }
  .il-media img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .il-content {
    width: 55%;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    -webkit-justify-content: center; justify-content: center;
    padding: 1vh 2.4vw;
  }
  .il-header-row {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-flex-wrap: wrap; flex-wrap: wrap;
    margin-bottom: 2vh;
  }
  .il-tag {
    display: inline-block;
    padding: 8px 18px; border-radius: 999px;
    font-size: 16px; font-size: 2.05vh; font-weight: 900; letter-spacing: 0.05em;
    border: 2px solid #22d3ee; background: #083344; color: #ffffff;
    margin-right: 10px;
  }
  .il-step-badge {
    display: inline-block;
    padding: 7px 15px; border-radius: 999px;
    font-size: 16px; font-size: 2vh; font-weight: 900;
    background: #f59e0b; color: #090d16;
  }
  .il-title { font-size: 38px; font-size: 5.3vh; font-weight: 900; line-height: 1.08; color: #ffffff; margin-bottom: 1.6vh; }
  .il-divider { width: 110px; height: 6px; border-radius: 999px; background: #22d3ee; margin-bottom: 2vh; }
  .il-body { font-size: 24px; font-size: 3.35vh; font-weight: 600; line-height: 1.34; color: #f1f5f9; white-space: pre-line; margin-bottom: 2.2vh; }
  .il-weather-box {
    display: inline-block; align-self: flex-start;
    padding: 8px 18px; border-radius: 12px;
    background: rgba(15,23,42,0.82); border: 2px solid rgba(56,189,248,0.65);
    font-size: 18px; font-size: 2.3vh; font-weight: 800; color: #bae6fd;
    margin-bottom: 1.8vh;
  }
  .il-cta {
    padding: 15px 22px; border-radius: 16px;
    font-size: 19px; font-size: 2.55vh; font-weight: 900; text-align: center;
    background: #f59e0b; border: 2px solid #fde68a; color: #090d16;
  }

  /* Full-screen 16:9 infographic/UI showcase slide (para mostrar físicamente App GEME) */
  .interlude-full {
    width: 100%; height: 100%;
    border-radius: 26px; border: 4px solid #fbbf24;
    background: #060f1c; overflow: hidden;
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    position: relative;
    box-shadow: 0 24px 60px rgba(0,0,0,0.62);
  }
  .interlude-full img {
    width: 100%; height: 100%;
    object-fit: contain; display: block;
  }
  .interlude-full-step {
    position: absolute; top: 18px; right: 20px;
    background: #fbbf24; color: #090d16;
    padding: 7px 16px; border-radius: 999px;
    font-size: 16px; font-size: 2.1vh; font-weight: 900;
    box-shadow: 0 8px 20px rgba(0,0,0,0.5);
  }

  /* Bottom bar + progress */
  .bottombar {
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: space-between; justify-content: space-between;
    padding: 1vh 2.2vw 1.4vh; background: rgba(7,13,26,0.9);
    border-top: 1px solid rgba(94, 162, 255, 0.24);
    font-size: 14px; font-size: 1.65vh; color: #cbd5e1; z-index: 10;
    -webkit-flex-shrink: 0; flex-shrink: 0;
  }
  .bottom-url { color: #22d3ee; font-weight: 800; }

  .progress-track { position: fixed; left: 0; right: 0; bottom: 0; height: 6px; background: rgba(255,255,255,0.12); z-index: 30; }
  .progress-fill { height: 100%; width: 0%; background: #22d3ee; background: linear-gradient(90deg, #22d3ee, #38bdf8, #f59e0b); }

  /* Floating auto-hide controls */
  .controls {
    position: fixed; right: 2vw; bottom: 7.2vh;
    display: -webkit-flex; display: flex;
    padding: 8px 10px; border-radius: 14px;
    background: rgba(7,13,26,0.92); border: 1px solid rgba(34,211,238,0.45);
    z-index: 40; transition: opacity 0.35s ease;
  }
  .controls.hidden { opacity: 0; pointer-events: none; }
  .ctrl-btn {
    background: rgba(30,41,59,0.95); color: #f8fafc;
    border: 1px solid rgba(148,163,184,0.35); border-radius: 9px;
    padding: 7px 13px; font-size: 14px; font-weight: 700; cursor: pointer;
    margin: 0 3px;
  }
  .ctrl-btn:hover, .ctrl-btn.active { background: #22d3ee; color: #04101f; border-color: #22d3ee; }

  /* Live Mode */
  .live-pill {
    display: inline-block;
    background: rgba(220, 38, 38, 0.28); border: 1.5px solid #ef4444; color: #fecaca;
    padding: 5px 15px; border-radius: 999px;
    font-size: 16px; font-size: 2vh; font-weight: 900; letter-spacing: 0.04em;
  }
  .live-dot {
    display: inline-block; width: 10px; height: 10px; border-radius: 50%;
    background: #ef4444; margin-right: 7px; vertical-align: middle;
  }

  .live-stage {
    width: 100%; height: 100%;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: row; flex-direction: row;
    min-height: 0;
  }
  .live-player-wrap {
    -webkit-flex: 1 1 74%; flex: 1 1 74%;
    position: relative; height: 100%;
    background: #000; border-radius: 20px; overflow: hidden;
    border: 2px solid rgba(239, 68, 68, 0.6);
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
  }
  .live-stage.layout-fullscreen .live-player-wrap { -webkit-flex: 1 1 100%; flex: 1 1 100%; }
  .live-player-wrap video, .live-player-wrap iframe {
    width: 100%; height: 100%; border: 0; background: #000; object-fit: contain; display: block;
  }
  .live-status-overlay {
    position: absolute; top: 0; right: 0; bottom: 0; left: 0;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    background: rgba(7, 13, 26, 0.88); text-align: center; padding: 3vh 3vw;
    z-index: 5;
  }
  .live-status-overlay.hidden { display: none; }
  .live-audio-btn {
    position: absolute; left: 16px; bottom: 16px; z-index: 8;
    background: rgba(7, 13, 26, 0.9); color: #fff;
    border: 1.5px solid #22d3ee; border-radius: 999px;
    padding: 9px 18px; font-size: 16px; font-weight: 800; cursor: pointer;
  }
  .live-sidebar {
    width: 25%; margin-left: 1.4vw;
    background: rgba(17, 29, 54, 0.92); border: 1px solid rgba(94, 162, 255, 0.28);
    border-radius: 20px; overflow: hidden;
    display: -webkit-flex; display: flex;
    -webkit-flex-direction: column; flex-direction: column;
    min-height: 0;
  }
  .live-side-head {
    padding: 10px 12px; background: rgba(7, 13, 26, 0.86);
    border-bottom: 1px solid rgba(94, 162, 255, 0.24);
    font-size: 13px; font-weight: 800; color: #22d3ee;
    text-transform: uppercase; text-align: center;
  }
  .live-side-img {
    background: #fff; -webkit-flex: 1 1 50%; flex: 1 1 50%; min-height: 0;
    display: -webkit-flex; display: flex;
    -webkit-align-items: center; align-items: center;
    -webkit-justify-content: center; justify-content: center;
    padding: 1.2vh 1vw; position: relative;
  }
  .live-side-img img { max-width: 100%; max-height: 100%; object-fit: contain; }
  .live-side-body { padding: 1.4vh 1.2vw 1.6vh; }
  .live-side-title { font-size: 17px; font-size: 2vh; font-weight: 800; line-height: 1.22; color: #fff; margin: 6px 0 8px; }
  .live-side-price { font-size: 24px; font-size: 3.1vh; font-weight: 900; color: #22d3ee; line-height: 1.05; margin-bottom: 6px; }

  /* Responsive para celulares y pantallas pequeñas (vertical y horizontal) */
  @media (max-width: 820px), (orientation: portrait) and (max-width: 1024px) {
    .topbar { padding: 8px 12px; -webkit-flex-wrap: wrap; flex-wrap: wrap; }
    .brand-logo { width: 32px; height: 32px; margin-right: 8px; }
    .brand-title { font-size: 14px; max-width: 52vw; }
    .brand-sub { font-size: 10px; }
    .top-center { -webkit-order: 3; order: 3; width: 100%; -webkit-flex: 0 0 100%; flex: 0 0 100%; padding: 6px 0 0; }
    .cat-pill { font-size: 13px; padding: 4px 12px; max-width: 92vw; }
    .info-chip { font-size: 11px; padding: 3px 8px; margin-left: 4px; }
    .info-chip.weather { display: none !important; }
    .slide-counter { font-size: 11px; min-width: 40px; margin-left: 6px; }
    .stage { padding: 10px 10px 12px; }
    .bottombar { padding: 7px 12px 10px; font-size: 11px; }
    .bottom-cta { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 58vw; }

    .cover-slide { padding: 16px; border-radius: 18px; }
    .cover-logo { width: 72px; height: 72px; margin-bottom: 10px; }
    .cover-kicker { font-size: 12px; }
    .cover-title { font-size: 28px; }
    .cover-sub { font-size: 14px; max-width: 92vw; margin-bottom: 12px; }
    .stat-chip { font-size: 12px; padding: 6px 10px; margin: 3px; }
    .cover-cta { font-size: 13px; padding: 8px 14px; }
    .cover-url { font-size: 13px; }

    /* En vertical: apila las tarjetas cómodamente con foto izquierda + info derecha */
    .grid-3 { -webkit-flex-direction: column; flex-direction: column; }
    .card, .grid-3.cols-2 .card, .grid-3.cols-1 .card {
      max-width: 100%; width: 100%; margin: 5px 0;
      -webkit-flex-direction: row; flex-direction: row;
      border-radius: 16px;
    }
    .card-img-stage { -webkit-flex: 0 0 42%; flex: 0 0 42%; width: 42%; height: 100%; padding: 8px; }
    .card-body { -webkit-flex: 1 1 58%; flex: 1 1 58%; width: 58%; padding: 10px 12px; -webkit-justify-content: space-between; justify-content: space-between; }
    .card-cat { font-size: 10px; }
    .card-title { font-size: 15px; height: auto; max-height: 3.7em; margin-bottom: 6px; }
    .card-footer { -webkit-flex-direction: column; flex-direction: column; -webkit-align-items: flex-start; align-items: flex-start; padding-top: 6px; }
    .price { font-size: 22px; }
    .price-bs { font-size: 11px; margin-bottom: 5px; }
    .badge { font-size: 10px; padding: 4px 8px; }
    .sku-tag { font-size: 10px; padding: 2px 6px; top: 6px; left: 6px; }

    /* Spotlight (1 producto) en vertical */
    .spotlight { -webkit-flex-direction: column; flex-direction: column; border-radius: 18px; }
    .spotlight-img { width: 100%; height: 48%; padding: 14px; }
    .spotlight-info { width: 100%; height: 52%; padding: 14px 16px; }
    .spotlight-cat { font-size: 12px; margin-bottom: 4px; }
    .spotlight-title { font-size: 21px; margin-bottom: 8px; }
    .spotlight-desc { font-size: 13px; margin-bottom: 8px; overflow: hidden; max-height: 4.2em; }
    .spotlight-price { font-size: 32px; }
    .spotlight-bs { font-size: 14px; margin-bottom: 8px; }

    /* Folios sorpresa en vertical */
    .interlude-card, .interlude-card.flip { -webkit-flex-direction: column; flex-direction: column; padding: 12px; border-radius: 18px; }
    .il-media { width: 100%; height: 38%; max-height: 38%; margin-bottom: 10px; border-radius: 14px; }
    .il-content { width: 100%; height: 62%; padding: 4px 6px; }
    .il-tag { font-size: 10px; padding: 4px 10px; margin-bottom: 8px; }
    .il-title { font-size: 20px; margin-bottom: 8px; }
    .il-divider { width: 60px; height: 4px; margin-bottom: 8px; }
    .il-body { font-size: 13px; margin-bottom: 10px; }
    .il-weather-box { font-size: 12px; padding: 5px 10px; margin-bottom: 8px; }
    .il-cta { font-size: 12px; padding: 8px 10px; }

    /* Modo En Vivo en vertical */
    .live-stage { -webkit-flex-direction: column; flex-direction: column; }
    .live-player-wrap { -webkit-flex: 0 0 58%; flex: 0 0 58%; width: 100%; border-radius: 14px; }
    .live-sidebar { width: 100%; -webkit-flex: 1 1 40%; flex: 1 1 40%; margin-left: 0; margin-top: 8px; border-radius: 14px; }
    .live-side-head { padding: 5px 8px; font-size: 11px; }
    .live-side-title { font-size: 14px; }
    .live-side-price { font-size: 18px; }
    .controls { right: 10px; bottom: 52px; padding: 5px 6px; }
    .ctrl-btn { padding: 5px 9px; font-size: 12px; }
  }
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

  <main class="stage" id="stage">
    <div class="slide">
      <div class="cover-slide">
        <img class="cover-logo" src="{{ $initialPayload['logo_url'] }}" alt="Logo">
        <div class="cover-kicker">{{ $initialPayload['config']['kicker'] }}</div>
        <h1 class="cover-title">{{ $initialPayload['config']['title'] }}</h1>
        @if(!empty($initialPayload['config']['subtitle']))
          <p class="cover-sub">{{ $initialPayload['config']['subtitle'] }}</p>
        @endif
        <div class="cover-cta">{{ $initialPayload['config']['footer_cta'] }}</div>
        <div class="cover-url">{{ $initialPayload['catalog_url'] }}</div>
      </div>
    </div>
  </main>

  <footer class="bottombar">
    <div class="bottom-cta" id="footerCta">{{ $initialPayload['config']['footer_cta'] }}</div>
    <div class="bottom-url" id="footerUrl">{{ $initialPayload['catalog_url'] }}</div>
  </footer>

  <div class="progress-track"><div class="progress-fill" id="progressFill"></div></div>

  <div class="controls" id="controls">
    <button type="button" class="ctrl-btn" id="btnPrev" title="Anterior">&#9664;</button>
    <button type="button" class="ctrl-btn active" id="btnPlay" title="Pausar/Reanudar">&#9208; Pausa</button>
    <button type="button" class="ctrl-btn" id="btnNext" title="Siguiente">&#9654;</button>
    <button type="button" class="ctrl-btn" id="btnRefresh" title="Actualizar ahora">&#8635; Sync</button>
    <button type="button" class="ctrl-btn" id="btnFS" title="Pantalla completa">&#9974; TV</button>
  </div>
</div>

<script>
/* ES5 puro para compatibilidad total con navegadores de Smart TV / Android TV antiguos */
(function () {
  var DATA_URL = @json($dataUrl);
  var CACHE_KEY = 'geme_tv_display_payload_v1';
  var WEATHER_CACHE_KEY = 'geme_tv_weather_v1';

  var THEME_STYLES = {
    cyber:     { accent: '#f43f5e', bg: 'linear-gradient(135deg, #2b0914 0%, #0b1e38 60%, #07101f 100%)', tagBg: '#9f1239', tagFg: '#ffe4e6', ctaBg: '#22d3ee', ctaLine: '#bae6fd', ctaFg: '#04101f' },
    tech_news: { accent: '#38bdf8', bg: 'linear-gradient(135deg, #092044 0%, #1d356b 55%, #0a1428 100%)', tagBg: '#0369a1', tagFg: '#e0f2fe', ctaBg: '#e0f2fe', ctaLine: '#7dd3fc', ctaFg: '#082f49' },
    geme:      { accent: '#fbbf24', bg: 'linear-gradient(135deg, #1b1507 0%, #0b2938 60%, #071926 100%)', tagBg: '#92400e', tagFg: '#fef3c7', ctaBg: '#f59e0b', ctaLine: '#fde68a', ctaFg: '#090d16' },
    humor:     { accent: '#fb923c', bg: 'linear-gradient(135deg, #2e1065 0%, #4c1d95 55%, #1e1b4b 100%)', tagBg: '#9a3412', tagFg: '#ffedd5', ctaBg: '#fb923c', ctaLine: '#fed7aa', ctaFg: '#1c0a00' },
    zuata:     { accent: '#34d399', bg: 'linear-gradient(135deg, #052e16 0%, #065f46 55%, #042f2e 100%)', tagBg: '#064e3b', tagFg: '#d1fae5', ctaBg: '#10b981', ctaLine: '#a7f3d0', ctaFg: '#022c22' },
    ia:        { accent: '#c084fc', bg: 'linear-gradient(135deg, #170b3b 0%, #1e1b4b 55%, #0f172a 100%)', tagBg: '#581c87', tagFg: '#f3e8ff', ctaBg: '#a855f7', ctaLine: '#e9d5ff', ctaFg: '#ffffff' },
    daily:     { accent: '#38bdf8', bg: 'linear-gradient(135deg, #082f49 0%, #0c4a6e 55%, #0f172a 100%)', tagBg: '#0369a1', tagFg: '#e0f2fe', ctaBg: '#38bdf8', ctaLine: '#bae6fd', ctaFg: '#082f49' },
    notice:    { accent: '#fb7185', bg: 'linear-gradient(135deg, #4c0519 0%, #881337 55%, #2e0716 100%)', tagBg: '#9f1239', tagFg: '#ffe4e6', ctaBg: '#fbbf24', ctaLine: '#fef3c7', ctaFg: '#1f0900' }
  };

  var payload = @json($initialPayload);
  try { localStorage.setItem(CACHE_KEY, JSON.stringify(payload)); } catch (e) {}

  var weatherInfo = null;
  var slides = [];
  var idx = 0;
  var playing = true;
  var timer = null;
  var progTimer = null;
  var slideStart = 0;
  var hideCtrlTimer = null;
  var pendingPayload = null;

  var liveActiveKey = null;
  var hlsInstance = null;
  var liveRetryTimer = null;
  var liveSideTimer = null;
  var liveSideIdx = 0;

  var appEl = document.getElementById('app');
  var stageEl = document.getElementById('stage');
  var topCatEl = document.getElementById('topCat');
  var counterEl = document.getElementById('slideCounter');
  var progressEl = document.getElementById('progressFill');
  var controlsEl = document.getElementById('controls');
  var btnPlay = document.getElementById('btnPlay');
  var weatherChip = document.getElementById('weatherChip');
  var bcvChip = document.getElementById('bcvChip');
  var clockChip = document.getElementById('clockChip');

  function esc(str) {
    if (str === null || str === undefined) return '';
    return String(str).replace(/[&<>"']/g, function (s) {
      if (s === '&') return '&amp;';
      if (s === '<') return '&lt;';
      if (s === '>') return '&gt;';
      if (s === '"') return '&quot;';
      return '&#39;';
    });
  }

  function fmtNum(val, decSep, thouSep) {
    var n = Number(val || 0);
    if (isNaN(n)) n = 0;
    var parts = n.toFixed(2).split('.');
    parts[0] = parts[0].replace(/\B(?=(\d{3})+(?!\d))/g, thouSep);
    return parts[0] + decSep + parts[1];
  }

  function fmtUsd(val) { return '$' + fmtNum(val, '.', ','); }
  function fmtBs(val) { return 'Bs. ' + fmtNum(val, ',', '.'); }

  function weatherCodeLabel(code) {
    if (code === 0) return ['\u2600', 'Despejado'];
    if (code <= 2) return ['\u26C5', 'Parcialmente nublado'];
    if (code === 3) return ['\u2601', 'Nublado'];
    if (code <= 48) return ['\uD83C\uDF2B', 'Neblina'];
    if (code <= 67) return ['\uD83C\uDF27', 'Lluvia'];
    if (code <= 82) return ['\uD83C\uDF26', 'Chubascos'];
    return ['\u26C8', 'Tormenta'];
  }

  function httpGetJson(url, onOk) {
    try {
      var xhr = new XMLHttpRequest();
      xhr.open('GET', url, true);
      xhr.onreadystatechange = function () {
        if (xhr.readyState === 4 && xhr.status >= 200 && xhr.status < 300) {
          try {
            var parsed = JSON.parse(xhr.responseText);
            onOk(parsed);
          } catch (e) {}
        }
      };
      xhr.send();
    } catch (e) {}
  }

  function updateClock() {
    var d = new Date();
    var h = d.getHours();
    var m = d.getMinutes();
    var ampm = h >= 12 ? 'p.m.' : 'a.m.';
    h = h % 12;
    if (h === 0) h = 12;
    clockChip.textContent = h + ':' + (m < 10 ? '0' + m : m) + ' ' + ampm;
  }

  function renderWeatherChip() {
    if (!weatherInfo || !payload || !payload.weather || !payload.weather.enabled) {
      weatherChip.style.display = 'none';
      return;
    }
    var shortLabel = String(weatherInfo.label || '').split(',')[0];
    weatherChip.textContent = weatherInfo.icon + ' ' + weatherInfo.temp + '\u00B0C ' + shortLabel;
    weatherChip.style.display = '';
  }

  function fetchWeather() {
    if (!payload || !payload.weather || !payload.weather.enabled) {
      weatherChip.style.display = 'none';
      return;
    }
    try {
      var raw = localStorage.getItem(WEATHER_CACHE_KEY);
      if (raw) {
        var cached = JSON.parse(raw);
        if (cached && (Date.now() - cached.ts) < 25 * 60 * 1000 && cached.label === payload.weather.label) {
          weatherInfo = cached;
          renderWeatherChip();
          return;
        }
      }
    } catch (e) {}

    var url = 'https://api.open-meteo.com/v1/forecast?latitude=' + encodeURIComponent(payload.weather.lat)
      + '&longitude=' + encodeURIComponent(payload.weather.lon)
      + '&current=temperature_2m,weather_code&timezone=America/Caracas';

    httpGetJson(url, function (data) {
      var cur = data && data.current ? data.current : null;
      if (!cur || typeof cur.temperature_2m !== 'number') return;
      var pair = weatherCodeLabel(Number(cur.weather_code || 0));
      weatherInfo = {
        ts: Date.now(),
        temp: Math.round(cur.temperature_2m),
        icon: pair[0],
        desc: pair[1],
        label: payload.weather.label
      };
      try { localStorage.setItem(WEATHER_CACHE_KEY, JSON.stringify(weatherInfo)); } catch (e) {}
      renderWeatherChip();
    });
  }

  function applyHeaderAndConfig() {
    var cfg = (payload && payload.config) ? payload.config : {};
    document.getElementById('brandLogo').src = payload.logo_url || '';
    document.getElementById('brandKicker').textContent = cfg.kicker || 'GEME';
    document.getElementById('brandDate').textContent = payload.date_label || '';
    document.getElementById('footerCta').textContent = cfg.footer_cta || '';
    document.getElementById('footerUrl').textContent = payload.catalog_url || '';

    if (cfg.show_prices === false) {
      if (appEl.className.indexOf('price-hidden') === -1) appEl.className += ' price-hidden';
    } else {
      appEl.className = appEl.className.replace(/\bprice-hidden\b/g, '').trim();
    }

    if (cfg.show_bcv_bar && payload.bcv_rate) {
      bcvChip.textContent = 'BCV: ' + fmtBs(payload.bcv_rate);
      bcvChip.style.display = '';
    } else {
      bcvChip.style.display = 'none';
    }
  }

  function getUrlModeOverride() {
    try {
      var m = String(window.location.search || '').match(/[?&]mode=([123])\b/);
      if (m) return Number(m[1]);
    } catch (e) {}
    return null;
  }

  function buildSlides() {
    applyHeaderAndConfig();
    var cfg = (payload && payload.config) ? payload.config : {};
    var products = (payload && payload.products && payload.products.length) ? payload.products : [];
    var interludes = (cfg.interludes_enabled !== false && payload && payload.interludes && payload.interludes.length) ? payload.interludes : [];
    var urlMode = getUrlModeOverride();
    var rawMode = urlMode || Number(cfg.mode || 3);
    var step = (rawMode === 1 || rawMode === 2 || rawMode === 3) ? rawMode : 3;
    var every = Math.max(2, Number(cfg.interlude_every) || 7);

    var catNames = [];
    var grouped = {};
    var i, p, key;
    for (i = 0; i < products.length; i++) {
      p = products[i];
      key = p.subcategory || 'General';
      if (!grouped[key]) {
        grouped[key] = [];
        catNames.push(key);
      }
      grouped[key].push(p);
    }

    var productSlides = [];
    for (i = 0; i < catNames.length; i++) {
      var cName = catNames[i];
      var list = grouped[cName];
      for (var j = 0; j < list.length; j += step) {
        productSlides.push({
          type: step === 1 ? 'single' : 'grid',
          cat: cName,
          items: list.slice(j, j + step)
        });
      }
    }

    var out = [{
      type: 'cover',
      cat: cfg.title || 'Catálogo',
      count: products.length,
      cats: catNames.length
    }];

    // Agrupar miniseries (continue_group === true) para reproducirlas consecutivamente (ej. GEME 1/3 -> 2/3 -> 3/3)
    var interludeBlocks = [];
    for (i = 0; i < interludes.length; i++) {
      if (interludes[i].continue_group && interludeBlocks.length > 0) {
        interludeBlocks[interludeBlocks.length - 1].push(interludes[i]);
      } else {
        interludeBlocks.push([interludes[i]]);
      }
    }

    var ilCursor = 0;
    for (i = 0; i < productSlides.length; i++) {
      out.push(productSlides[i]);
      if (interludeBlocks.length > 0 && ((i + 1) % every === 0) && i < productSlides.length - 1) {
        var blk = interludeBlocks[ilCursor % interludeBlocks.length];
        for (var b = 0; b < blk.length; b++) {
          out.push({ type: 'interlude', cat: blk[b].tag, item: blk[b] });
        }
        ilCursor++;
      }
    }
    if (productSlides.length === 0 && interludes.length > 0) {
      for (i = 0; i < interludes.length; i++) {
        out.push({ type: 'interlude', cat: interludes[i].tag, item: interludes[i] });
      }
    }

    slides = out;
    if (idx >= slides.length) idx = 0;
  }

  function preloadSlide(slideIndex) {
    if (!slides.length) return;
    var s = slides[(slideIndex + slides.length) % slides.length];
    if (!s) return;
    if (s.type === 'interlude' && s.item && s.item.image) {
      var im1 = new Image(); im1.src = s.item.image;
    } else if (s.items) {
      for (var i = 0; i < s.items.length; i++) {
        if (s.items[i].image) {
          var im2 = new Image(); im2.src = s.items[i].image;
        }
      }
    }
  }

  function isLiveOn(p) {
    return Boolean(p && p.live && p.live.enabled && p.live.embed_url);
  }

  function liveSignature(p) {
    if (!isLiveOn(p)) return '';
    var l = p.live;
    return [l.embed_url, l.type, l.layout, l.title, l.subtitle, l.muted ? '1' : '0'].join('|');
  }

  function stopLivePlayback() {
    clearTimeout(liveRetryTimer);
    clearInterval(liveSideTimer);
    if (hlsInstance) {
      try { hlsInstance.destroy(); } catch (e) {}
      hlsInstance = null;
    }
    liveActiveKey = null;
  }

  function renderLiveSidebarCard() {
    var box = document.getElementById('liveSideContent');
    if (!box) return;
    var products = (payload && payload.products) ? payload.products : [];
    if (!products.length) {
      var sub = (payload && payload.config && payload.config.subtitle) ? payload.config.subtitle : '';
      box.innerHTML = '<div style="padding:18px;color:#cbd5e1;font-size:16px;">' + esc(sub) + '</div>';
      return;
    }
    var p = products[liveSideIdx % products.length];
    liveSideIdx = (liveSideIdx + 1) % products.length;
    var cfg = (payload && payload.config) ? payload.config : {};
    var badgeCls = p.in_stock ? 'badge badge-stock' : 'badge badge-order';
    var badgeTxt = p.in_stock ? 'Disponible en tienda' : 'Bajo pedido · Pregunta';
    var bsHtml = (cfg.show_prices && cfg.show_bs && p.price_bs) ? '<div class="price-bs">' + esc(fmtBs(p.price_bs)) + '</div>' : '';
    var priceHtml = cfg.show_prices ? '<div class="live-side-price">' + esc(fmtUsd(p.price_usd)) + '</div>' + bsHtml : '';
    var skuHtml = p.id ? '<div class="sku-tag">' + esc(p.id) + '</div>' : '';
    box.innerHTML = '<div class="live-side-img">' + skuHtml + '<img src="' + esc(p.image) + '" alt="' + esc(p.title) + '"></div>'
      + '<div class="live-side-body">'
      + '<div class="card-cat">' + esc(p.subcategory) + '</div>'
      + '<div class="live-side-title">' + esc(p.title) + '</div>'
      + priceHtml
      + '<div class="' + badgeCls + '">' + badgeTxt + '</div>'
      + '</div>';
  }

  function attachHlsStream(videoEl, url, overlayEl, statusTextEl) {
    clearTimeout(liveRetryTimer);
    if (hlsInstance) {
      try { hlsInstance.destroy(); } catch (e) {}
      hlsInstance = null;
    }

    function showWaiting(msg) {
      if (statusTextEl) statusTextEl.textContent = msg;
      if (overlayEl) overlayEl.className = 'live-status-overlay';
    }
    function hideWaiting() {
      if (overlayEl) overlayEl.className = 'live-status-overlay hidden';
    }

    videoEl.addEventListener('playing', hideWaiting);

    if (window.Hls && window.Hls.isSupported()) {
      hlsInstance = new window.Hls({
        lowLatencyMode: true,
        backBufferLength: 30,
        liveSyncDurationCount: 2,
        enableWorker: true
      });
      hlsInstance.loadSource(url);
      hlsInstance.attachMedia(videoEl);
      hlsInstance.on(window.Hls.Events.MANIFEST_PARSED, function () {
        var pr = videoEl.play();
        if (pr && pr.catch) pr.catch(function () {});
      });
      hlsInstance.on(window.Hls.Events.ERROR, function (_, data) {
        if (data && data.fatal) {
          showWaiting('Conectando señal en vivo… reintentando automáticamente');
          try { hlsInstance.destroy(); } catch (e) {}
          hlsInstance = null;
          liveRetryTimer = setTimeout(function () {
            if (isLiveOn(payload)) attachHlsStream(videoEl, url, overlayEl, statusTextEl);
          }, 4000);
        }
      });
    } else if (videoEl.canPlayType('application/vnd.apple.mpegurl')) {
      videoEl.src = url;
      var pr2 = videoEl.play();
      if (pr2 && pr2.catch) pr2.catch(function () {});
      videoEl.onerror = function () {
        showWaiting('Esperando señal en vivo… reintentando');
        liveRetryTimer = setTimeout(function () {
          if (isLiveOn(payload)) attachHlsStream(videoEl, url, overlayEl, statusTextEl);
        }, 4000);
      };
    } else {
      showWaiting('Este navegador no soporta HLS (.m3u8). Usa el enlace WebRTC / iframe.');
    }
  }

  function enterLiveMode() {
    clearTimeout(timer);
    clearInterval(progTimer);
    stopLivePlayback();
    applyHeaderAndConfig();

    var live = payload.live;
    var cfg = (payload && payload.config) ? payload.config : {};
    liveActiveKey = liveSignature(payload);
    progressEl.style.width = '100%';
    counterEl.textContent = 'LIVE';
    topCatEl.innerHTML = '<span class="live-pill"><span class="live-dot"></span>EN VIVO · ' + esc(live.title) + '</span>';
    document.getElementById('footerCta').textContent = live.subtitle || cfg.footer_cta || '';

    var isLbar = live.layout !== 'fullscreen';
    var sidebarHtml = isLbar
      ? '<aside class="live-sidebar"><div class="live-side-head">Catálogo en tienda</div><div id="liveSideContent" style="display:flex;flex-direction:column;flex:1;min-height:0;"></div></aside>'
      : '';

    var mediaHtml;
    if (live.type === 'iframe') {
      mediaHtml = '<iframe src="' + esc(live.embed_url) + '" allow="autoplay; fullscreen; encrypted-media; picture-in-picture" allowfullscreen></iframe>';
    } else {
      mediaHtml = '<video id="liveVideo" autoplay playsinline ' + (live.muted ? 'muted ' : '') + (live.type === 'video' ? 'loop ' : '') + '></video>'
        + '<button type="button" class="live-audio-btn" id="liveAudioBtn">' + (live.muted ? '\uD83D\uDD0A Activar audio' : '\uD83D\uDD07 Silenciar') + '</button>'
        + '<div class="live-status-overlay' + (live.type === 'video' ? ' hidden' : '') + '" id="liveOverlay">'
        + '<div class="live-pill"><span class="live-dot"></span>EN VIVO</div>'
        + '<div style="font-size:28px;font-weight:800;margin:14px 0 8px;">' + esc(live.title) + '</div>'
        + '<div id="liveStatusText" style="font-size:18px;color:#cbd5e1;">Conectando señal en vivo…</div>'
        + '</div>';
    }

    stageEl.innerHTML = '<div class="live-stage ' + (isLbar ? 'layout-lbar' : 'layout-fullscreen') + '">'
      + '<div class="live-player-wrap">' + mediaHtml + '</div>' + sidebarHtml + '</div>';

    if (isLbar) {
      renderLiveSidebarCard();
      liveSideTimer = setInterval(renderLiveSidebarCard, 8000);
    }

    var videoEl = document.getElementById('liveVideo');
    var audioBtn = document.getElementById('liveAudioBtn');
    if (videoEl) {
      if (audioBtn) {
        audioBtn.addEventListener('click', function () {
          videoEl.muted = !videoEl.muted;
          var pr = videoEl.play();
          if (pr && pr.catch) pr.catch(function () {});
          audioBtn.textContent = videoEl.muted ? '\uD83D\uDD0A Activar audio' : '\uD83D\uDD07 Silenciar';
        });
      }
      if (live.type === 'hls') {
        var startHls = function () {
          attachHlsStream(
            videoEl,
            live.embed_url,
            document.getElementById('liveOverlay'),
            document.getElementById('liveStatusText')
          );
        };
        if (window.Hls) startHls();
        else setTimeout(startHls, 600);
      } else if (live.type === 'video') {
        videoEl.src = live.embed_url;
        var pr3 = videoEl.play();
        if (pr3 && pr3.catch) pr3.catch(function () {});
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

    var s = slides[idx];
    var cfg = (payload && payload.config) ? payload.config : {};
    topCatEl.textContent = s.cat || cfg.title || '';
    counterEl.textContent = (idx + 1) + ' / ' + slides.length;

    if (s.type === 'cover') {
      stageEl.innerHTML = '<div class="slide"><div class="cover-slide">'
        + '<img class="cover-logo" src="' + esc(payload.logo_url) + '" alt="Logo">'
        + '<div class="cover-kicker">' + esc(cfg.kicker) + '</div>'
        + '<h1 class="cover-title">' + esc(cfg.title) + '</h1>'
        + (cfg.subtitle ? '<p class="cover-sub">' + esc(cfg.subtitle) + '</p>' : '')
        + '<div class="cover-stats">'
        + '<div class="stat-chip"><strong>' + s.count + '</strong> productos</div>'
        + '<div class="stat-chip"><strong>' + s.cats + '</strong> categorías</div>'
        + '<div class="stat-chip">' + esc(payload.date_label) + '</div>'
        + '</div>'
        + '<div class="cover-cta">' + esc(cfg.footer_cta) + '</div>'
        + '<div class="cover-url">' + esc(payload.catalog_url) + '</div>'
        + '</div></div>';
    } else if (s.type === 'interlude') {
      var il = s.item;
      var st = THEME_STYLES[il.theme] || THEME_STYLES.geme;
      var stepHtml = il.step_badge
        ? '<div class="il-step-badge" style="background:' + st.accent + ';color:#090d16;">' + esc(il.step_badge) + '</div>'
        : '';
      if (il.full_visual) {
        var fullStep = il.step_badge ? '<div class="interlude-full-step">' + esc(il.step_badge) + '</div>' : '';
        stageEl.innerHTML = '<div class="slide"><div class="interlude-full" style="border-color:' + st.accent + ';">'
          + '<img src="' + esc(il.image) + '" alt="' + esc(il.title) + '">'
          + fullStep
          + '</div></div>';
      } else {
        var weatherHtml = (il.show_weather && weatherInfo)
          ? '<div class="il-weather-box">' + esc(weatherInfo.icon) + ' ' + weatherInfo.temp + '\u00B0C · ' + esc(weatherInfo.desc) + ' en ' + esc(weatherInfo.label) + '</div>'
          : '';
        stageEl.innerHTML = '<div class="slide">'
          + '<div class="interlude-card' + (il.flip ? ' flip' : '') + '" style="border-color:' + st.accent + ';background:' + st.bg + ';">'
          + '<div class="il-media" style="border-color:' + st.accent + ';"><img src="' + esc(il.image) + '" alt="' + esc(il.title) + '"></div>'
          + '<div class="il-content">'
          + '<div class="il-header-row"><div class="il-tag" style="border-color:' + st.accent + ';background:' + st.tagBg + ';color:' + (st.tagFg || '#ffffff') + ';">' + esc(il.tag) + '</div>' + stepHtml + '</div>'
          + '<h2 class="il-title">' + esc(il.title) + '</h2>'
          + '<div class="il-divider" style="background:' + st.accent + ';"></div>'
          + '<p class="il-body">' + esc(il.body) + '</p>'
          + weatherHtml
          + '<div class="il-cta" style="background:' + st.ctaBg + ';border-color:' + st.ctaLine + ';color:' + st.ctaFg + ';">' + esc(il.cta) + '</div>'
          + '</div></div></div>';
      }
    } else if (s.type === 'single') {
      var p = s.items[0];
      var badgeCls = p.in_stock ? 'badge badge-stock' : 'badge badge-order';
      var badgeTxt = p.in_stock ? '\u2713 Disponible en tienda' : '\u2605 Disponible bajo pedido · Consulta al vendedor';
      var bsHtml = (cfg.show_bs && p.price_bs) ? '<div class="spotlight-bs">' + esc(fmtBs(p.price_bs)) + ' (BCV)</div>' : '';
      stageEl.innerHTML = '<div class="slide"><div class="spotlight">'
        + '<div class="spotlight-img">' + (p.id ? '<div class="sku-tag">COD: ' + esc(p.id) + '</div>' : '') + '<img src="' + esc(p.image) + '" alt="' + esc(p.title) + '"></div>'
        + '<div class="spotlight-info">'
        + '<div class="spotlight-cat">' + esc(p.subcategory) + '</div>'
        + '<h2 class="spotlight-title">' + esc(p.title) + '</h2>'
        + (p.description ? '<p class="spotlight-desc">' + esc(p.description) + '</p>' : '')
        + '<div class="spotlight-price-wrap"><div class="spotlight-price">' + esc(fmtUsd(p.price_usd)) + '</div>' + bsHtml + '</div>'
        + '<div class="' + badgeCls + '" style="align-self:flex-start;padding:10px 18px;font-size:18px;">' + badgeTxt + '</div>'
        + '</div></div></div>';
    } else {
      var colsCls = s.items.length === 1 ? 'cols-1' : (s.items.length === 2 ? 'cols-2' : '');
      var cards = '';
      for (var i = 0; i < s.items.length; i++) {
        var it = s.items[i];
        var bCls = it.in_stock ? 'badge badge-stock' : 'badge badge-order';
        var bTxt = it.in_stock ? 'En tienda' : 'Bajo pedido · Pregunta';
        var bs = (cfg.show_bs && it.price_bs) ? '<div class="price-bs">' + esc(fmtBs(it.price_bs)) + '</div>' : '';
        cards += '<article class="card">'
          + '<div class="card-img-stage">'
          + (it.id ? '<div class="sku-tag">' + esc(it.id) + '</div>' : '')
          + '<img src="' + esc(it.image) + '" alt="' + esc(it.title) + '">'
          + '</div>'
          + '<div class="card-body">'
          + '<div class="card-cat">' + esc(it.subcategory) + '</div>'
          + '<h2 class="card-title">' + esc(it.title) + '</h2>'
          + '<div class="card-footer">'
          + '<div class="price-wrap"><div class="price">' + esc(fmtUsd(it.price_usd)) + '</div>' + bs + '</div>'
          + '<div class="' + bCls + '">' + bTxt + '</div>'
          + '</div></div></article>';
      }
      stageEl.innerHTML = '<div class="slide"><div class="grid-3 ' + colsCls + '">' + cards + '</div></div>';
    }

    preloadSlide(idx + 1);
    restartTimer();
  }

  function restartTimer() {
    clearTimeout(timer);
    clearInterval(progTimer);
    progressEl.style.width = '0%';
    if (!playing) return;

    var cfgSec = (payload && payload.config && payload.config.seconds) ? Number(payload.config.seconds) : 7;
    var baseSec = Math.max(4, cfgSec || 7);
    var curSlide = slides[idx];
    var durationMs = (curSlide && curSlide.type === 'interlude' ? baseSec + 2 : baseSec) * 1000;
    slideStart = Date.now();

    progTimer = setInterval(function () {
      if (!playing) return;
      var pct = Math.min(100, ((Date.now() - slideStart) / durationMs) * 100);
      progressEl.style.width = pct.toFixed(1) + '%';
    }, 120);

    timer = setTimeout(function () {
      var nextIdx = (idx + 1) % slides.length;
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

  function syncFromServer(applyImmediately) {
    var sep = DATA_URL.indexOf('?') === -1 ? '?' : '&';
    httpGetJson(DATA_URL + sep + '_t=' + Date.now(), function (fresh) {
      if (!fresh || !fresh.config) return;
      try { localStorage.setItem(CACHE_KEY, JSON.stringify(fresh)); } catch (e) {}

      var dateChanged = fresh.date_key !== payload.date_key;
      var liveChanged = liveSignature(fresh) !== liveSignature(payload);
      var versionChanged = fresh.content_version && fresh.content_version !== payload.content_version;

      if (applyImmediately || dateChanged || liveChanged || versionChanged) {
        payload = fresh;
        pendingPayload = null;
        buildSlides();
        renderSlide();
        fetchWeather();
      } else {
        pendingPayload = fresh;
      }
    });
  }

  function go(delta) {
    if (!slides.length) return;
    idx = (idx + delta + slides.length) % slides.length;
    renderSlide();
  }

  function togglePlay() {
    playing = !playing;
    btnPlay.textContent = playing ? '\u23F8 Pausa' : '\u25B6 Reanudar';
    btnPlay.className = playing ? 'ctrl-btn active' : 'ctrl-btn';
    restartTimer();
  }

  function toggleFullscreen() {
    var docEl = document.documentElement;
    var fsEl = document.fullscreenElement || document.webkitFullscreenElement;
    if (!fsEl) {
      if (docEl.requestFullscreen) docEl.requestFullscreen();
      else if (docEl.webkitRequestFullscreen) docEl.webkitRequestFullscreen();
    } else {
      if (document.exitFullscreen) document.exitFullscreen();
      else if (document.webkitExitFullscreen) document.webkitExitFullscreen();
    }
  }

  function showControlsTemporarily() {
    controlsEl.className = 'controls';
    document.body.className = document.body.className.replace(/\bcursor-hidden\b/g, '').trim();
    clearTimeout(hideCtrlTimer);
    hideCtrlTimer = setTimeout(function () {
      controlsEl.className = 'controls hidden';
      if (document.body.className.indexOf('cursor-hidden') === -1) {
        document.body.className = (document.body.className + ' cursor-hidden').trim();
      }
    }, 3500);
  }

  function requestWakeLock() {
    try {
      if (navigator && navigator.wakeLock && navigator.wakeLock.request) {
        navigator.wakeLock.request('screen').catch(function () {});
      }
    } catch (e) {}
  }

  document.getElementById('btnPrev').addEventListener('click', function () { go(-1); });
  document.getElementById('btnNext').addEventListener('click', function () { go(1); });
  btnPlay.addEventListener('click', togglePlay);
  document.getElementById('btnRefresh').addEventListener('click', function () { syncFromServer(true); });
  document.getElementById('btnFS').addEventListener('click', toggleFullscreen);

  window.addEventListener('mousemove', showControlsTemporarily);
  window.addEventListener('touchstart', showControlsTemporarily);
  window.addEventListener('keydown', function (e) {
    showControlsTemporarily();
    var k = e.key || '';
    var kc = e.keyCode || 0;
    if (isLiveOn(payload)) {
      if (k === ' ' || k === 'Enter' || kc === 13 || kc === 32 || k === 'a' || k === 'A' || k === 'm' || k === 'M') {
        if (e.preventDefault) e.preventDefault();
        var ab = document.getElementById('liveAudioBtn');
        if (ab) ab.click();
      } else if (k === 'f' || k === 'F') {
        toggleFullscreen();
      }
      return;
    }
    if (k === 'ArrowRight' || kc === 39) go(1);
    else if (k === 'ArrowLeft' || kc === 37) go(-1);
    else if (k === ' ' || k === 'Enter' || kc === 13 || kc === 32) {
      if (e.preventDefault) e.preventDefault();
      togglePlay();
    } else if (k === 'f' || k === 'F') {
      toggleFullscreen();
    }
  });

  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') requestWakeLock();
  });

  updateClock();
  setInterval(updateClock, 15000);
  setInterval(function () { syncFromServer(false); }, 30 * 1000);
  setInterval(fetchWeather, 30 * 60 * 1000);

  buildSlides();
  renderSlide();
  fetchWeather();
  requestWakeLock();
  showControlsTemporarily();
})();
</script>
</body>
</html>
