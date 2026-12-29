<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\WebcastMessage;
use Illuminate\Support\Facades\Cache;

/**
 * Sala interactiva de Webcast (/webcast) con video en vivo y chat público sin clave.
 * Desactivada por defecto (opt-in por tienda en /settings/webcast).
 */
class WebcastService
{
    private const VIEWER_CACHE_KEY = 'webcast_active_viewers_v1';
    private const VIEWER_TTL_SECONDS = 45;

    public function isEnabled(): bool
    {
        return Setting::get('webcast_enabled', '0') === '1';
    }

    public function getConfig(): array
    {
        $businessName = trim((string) Setting::get('business_name', config('app.name', 'GEME'))) ?: 'GEME';
        $fallbackStreamUrl = trim((string) Setting::get('tv_display_live_url', ''));
        $streamUrl = trim((string) Setting::get('webcast_stream_url', ''));

        if ($streamUrl === '' && $fallbackStreamUrl !== '') {
            $streamUrl = $fallbackStreamUrl;
        }

        return [
            'enabled' => $this->isEnabled(),
            'title' => trim((string) Setting::get('webcast_title', 'Presentación en vivo · ' . $businessName)) ?: ('Presentación en vivo · ' . $businessName),
            'subtitle' => trim((string) Setting::get('webcast_subtitle', 'Demostración en directo — Haz tus preguntas en el chat sin registrarte')),
            'stream_url' => $streamUrl,
            'is_live' => Setting::get('webcast_is_live', '1') === '1',
            'chat_enabled' => Setting::get('webcast_chat_enabled', '1') === '1',
            'welcome_message' => trim((string) Setting::get('webcast_welcome_message', '¡Bienvenidos! Escribe tu nombre abajo y déjanos tus preguntas en vivo.')),
            'cta_label' => trim((string) Setting::get('webcast_cta_label', 'Solicitar información por WhatsApp')),
            'cta_url' => trim((string) Setting::get('webcast_cta_url', '')),
            'business_name' => $businessName,
        ];
    }

    public function saveConfig(array $data): void
    {
        Setting::set('webcast_enabled', ! empty($data['enabled']) ? '1' : '0');
        Setting::set('webcast_title', trim((string) ($data['title'] ?? '')));
        Setting::set('webcast_subtitle', trim((string) ($data['subtitle'] ?? '')));
        Setting::set('webcast_stream_url', trim((string) ($data['stream_url'] ?? '')));
        Setting::set('webcast_is_live', ! empty($data['is_live']) ? '1' : '0');
        Setting::set('webcast_chat_enabled', ! empty($data['chat_enabled']) ? '1' : '0');
        Setting::set('webcast_welcome_message', trim((string) ($data['welcome_message'] ?? '')));
        Setting::set('webcast_cta_label', trim((string) ($data['cta_label'] ?? '')));
        Setting::set('webcast_cta_url', trim((string) ($data['cta_url'] ?? '')));
    }

    public function detectStreamKind(string $url): string
    {
        $lower = strtolower(trim($url));
        if ($lower === '') {
            return 'none';
        }
        if (str_contains($lower, '.m3u8')) {
            return 'hls';
        }
        if (preg_match('/\.(mp4|webm)(\?|$)/', $lower)) {
            return 'video';
        }

        return 'iframe';
    }

    public function recordViewerHeartbeat(?string $viewerId): int
    {
        $now = time();
        $viewers = Cache::get(self::VIEWER_CACHE_KEY, []);
        if (! is_array($viewers)) {
            $viewers = [];
        }

        // Purge expired heartbeats
        foreach ($viewers as $id => $ts) {
            if (! is_int($ts) || ($now - $ts) > self::VIEWER_TTL_SECONDS) {
                unset($viewers[$id]);
            }
        }

        $cleanId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string) $viewerId);
        if ($cleanId !== '' && strlen($cleanId) <= 64) {
            $viewers[$cleanId] = $now;
            // Cap map size to avoid unbounded memory usage under load
            if (count($viewers) > 2000) {
                asort($viewers);
                $viewers = array_slice($viewers, -2000, null, true);
            }
            Cache::put(self::VIEWER_CACHE_KEY, $viewers, now()->addMinutes(5));
        }

        return count($viewers);
    }

    public function buildStatePayload(?string $viewerId = null, int $limit = 80): array
    {
        $cfg = $this->getConfig();
        $streamKind = $this->detectStreamKind($cfg['stream_url']);

        $messages = WebcastMessage::visible()
            ->orderByDesc('id')
            ->limit(max(1, min(150, $limit)))
            ->get()
            ->reverse()
            ->values()
            ->map(fn (WebcastMessage $m) => $m->toPublicArray())
            ->all();

        $pinnedModel = WebcastMessage::visible()
            ->where('is_pinned', true)
            ->orderByDesc('updated_at')
            ->first();

        $viewers = $this->recordViewerHeartbeat($viewerId);

        return [
            'title' => $cfg['title'],
            'subtitle' => $cfg['subtitle'],
            'is_live' => $cfg['is_live'] && $cfg['stream_url'] !== '',
            'stream_url' => $cfg['is_live'] ? $cfg['stream_url'] : '',
            'stream_kind' => $cfg['is_live'] ? $streamKind : 'none',
            'chat_enabled' => $cfg['chat_enabled'],
            'welcome_message' => $cfg['welcome_message'],
            'cta_label' => $cfg['cta_label'],
            'cta_url' => $cfg['cta_url'],
            'viewers' => max(1, $viewers),
            'pinned' => $pinnedModel ? $pinnedModel->toPublicArray() : null,
            'messages' => $messages,
        ];
    }
}
