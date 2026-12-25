# GEME Live Streaming Microservice (`services/live`)

Microservidor de transmisión en vivo 100% propio basado en **MediaMTX + Nginx** (~35 MB), sin depender de YouTube ni Twitch. Diseñado para desplegarse como una app independiente en **CapRover** (ej. `live.quorixtech.eu`) y conectarse directamente al **Modo En Vivo** de `/tv` en GEME.

## Variables de entorno en CapRover (App Configs)

| Variable | Obligatoria | Ejemplo | Descripción |
|---|---|---|---|
| `LIVE_PUBLISH_USER` | No (default `streamer`) | `quorixlive` | Usuario para emitir desde OBS o cámara web |
| `LIVE_PUBLISH_PASS` | **Sí** | *(contraseña fuerte)* | Contraseña obligatoria para publicar (sin ella el contenedor no arranca por seguridad) |
| `LIVE_ALLOW_ORIGIN` | No (default `*`) | `https://tienda.quorixtech.eu` | Origen CORS permitido para el reproductor HLS/WebRTC |
| `LIVE_PUBLIC_HOST` | Recomendada | `live.quorixtech.eu` | Dominio o IP pública del servidor (necesario para WebRTC/cámara desde navegador) |

## Configuración en CapRover

1. **HTTP Settings:**
   - **Container HTTP Port:** `8080`
   - Activar **Enable HTTPS** y **Force HTTPS** (y conectar dominio personalizado ej. `live.quorixtech.eu`).
2. **App Configs → Port Mapping (para emitir con OBS Studio vía RTMP y/o WebRTC):**
   - `1935` → `1935` (TCP, para **RTMP** desde OBS Studio o Larix Broadcaster en el celular)
   - `8189` → `8189` (UDP y TCP, opcional si emites por **WebRTC** directo desde navegador)

## Cómo emitir en vivo

### Opción 1: Desde OBS Studio (PC / torneo Esports / charla con diapositivas)
- **Servidor:** `rtmp://live.quorixtech.eu:1935/live`
- **Clave de transmisión:** `evento?user=TU_USUARIO&pass=TU_CONTRASENA`
- **Configuración recomendada para Smart TV 32":** `1280×720`, `30 fps`, bitrate `2000–2500 kbps`, Keyframe Interval `2 s`, perfil `x264 veryfast`, audio AAC `128 kbps`.

### Opción 2: Directo desde el navegador del celular o laptop (WebRTC sin instalar OBS)
- Abre en Chrome/Safari: `https://live.quorixtech.eu/webrtc/live/publish`
- Introduce tu `LIVE_PUBLISH_USER` y `LIVE_PUBLISH_PASS` y pulsa publicar cámara/micrófono.

## URL para pegar en GEME (`/settings/tv` → Modo En Vivo)
- **HLS (recomendado para Android TV / máxima compatibilidad):**
  `https://live.quorixtech.eu/hls/live/index.m3u8` *(si usaste clave `evento` en `/live`, la ruta es `https://live.quorixtech.eu/hls/live/evento/index.m3u8`)*
- **WebRTC player (latencia < 1 segundo):**
  `https://live.quorixtech.eu/webrtc/live/`
