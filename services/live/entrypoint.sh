#!/bin/sh
set -eu

PUBLISH_USER="${LIVE_PUBLISH_USER:-streamer}"
PUBLISH_PASS="${LIVE_PUBLISH_PASS:-}"
ALLOW_ORIGIN="${LIVE_ALLOW_ORIGIN:-*}"
PUBLIC_HOST="${LIVE_PUBLIC_HOST:-}"

if [ -z "$PUBLISH_PASS" ]; then
    echo "ERROR: LIVE_PUBLISH_PASS environment variable must be set to prevent unauthorized publishing." >&2
    exit 1
fi

# Escape single quotes for YAML single-quoted strings
esc_yaml() {
    printf "%s" "$1" | sed "s/'/''/g"
}

USER_ESC=$(esc_yaml "$PUBLISH_USER")
PASS_HASH=$(printf '%s' "$PUBLISH_PASS" | openssl dgst -binary -sha256 | openssl base64 -A)
ORIG_ESC=$(esc_yaml "$ALLOW_ORIGIN")

ADDITIONAL_HOSTS_YAML="[]"
ALLOW_ORIGINS_YAML="['${ORIG_ESC}']"
if [ -n "$PUBLIC_HOST" ]; then
    HOST_ESC=$(esc_yaml "$PUBLIC_HOST")
    ADDITIONAL_HOSTS_YAML="['${HOST_ESC}']"
    if [ "$ALLOW_ORIGIN" != "*" ] && [ "$ALLOW_ORIGIN" != "https://${PUBLIC_HOST}" ]; then
        ALLOW_ORIGINS_YAML="['${ORIG_ESC}', 'https://${HOST_ESC}']"
    fi
fi

cat > /tmp/mediamtx.yml <<EOF
logLevel: info
logDestinations: [stdout]

rtsp: no
srt: no

rtmp: yes
rtmpAddress: :1935

hls: yes
hlsAddress: 127.0.0.1:8888
hlsAllowOrigins: ${ALLOW_ORIGINS_YAML}
hlsVariant: lowLatency
hlsSegmentCount: 7
hlsSegmentDuration: 1s
hlsPartDuration: 200ms

webrtc: yes
webrtcAddress: 127.0.0.1:8889
webrtcAllowOrigins: ${ALLOW_ORIGINS_YAML}
webrtcLocalUDPAddress: :8189
webrtcLocalTCPAddress: :8189
webrtcAdditionalHosts: ${ADDITIONAL_HOSTS_YAML}

authMethod: internal
authInternalUsers:
  - user: '${USER_ESC}'
    pass: 'sha256:${PASS_HASH}'
    ips: []
    permissions:
      - action: publish
      - action: read
  - user: any
    pass: ''
    ips: []
    permissions:
      - action: read

paths:
  all_others:
EOF

echo "Starting MediaMTX (publisher user: ${PUBLISH_USER}, CORS: ${ALLOW_ORIGIN})..."
/usr/local/bin/mediamtx /tmp/mediamtx.yml &
MTX_PID=$!

# Stop cleanly if MediaMTX exits prematurely
sleep 1
if ! kill -0 "$MTX_PID" 2>/dev/null; then
    echo "ERROR: MediaMTX failed to start." >&2
    exit 1
fi

echo "Starting Nginx reverse proxy on :8080..."
exec nginx -g 'daemon off;'
