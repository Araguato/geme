<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\WebcastMessage;
use App\Services\WebcastService;
use Illuminate\Http\Request;

class WebcastController extends Controller
{
    public function show(Request $request, WebcastService $webcast)
    {
        abort_unless($webcast->isEnabled(), 404);

        $user = $request->user();
        $isAdmin = $user && method_exists($user, 'hasRole') && $user->hasRole('admin');

        return view('webcast.show', [
            'initialState' => $webcast->buildStatePayload(),
            'config' => $webcast->getConfig(),
            'isAdmin' => $isAdmin,
            'hostDisplayName' => $isAdmin ? ($user->name ?: 'Anfitrión') : '',
            'stateUrl' => route('webcast.state'),
            'postUrl' => route('webcast.messages.store'),
            'settingsUrl' => $isAdmin ? route('settings.webcast.edit') : null,
            'studioUrl' => $isAdmin ? route('settings.webcast.studio') : null,
        ]);
    }

    public function studio(Request $request, WebcastService $webcast)
    {
        $config = $webcast->getConfig();
        $user = $request->user();

        // Derive default WHIP publish URL from configured playback URL
        $defaultWhipUrl = $this->deriveWhipUrl($config['stream_url']);

        return view('webcast.studio', [
            'config' => $config,
            'defaultWhipUrl' => $defaultWhipUrl,
            'hostDisplayName' => $user?->name ?: 'Anfitrión',
            'webcastUrl' => route('webcast.show'),
            'settingsUrl' => route('settings.webcast.edit'),
            'stateUrl' => route('webcast.state'),
            'postUrl' => route('webcast.messages.store'),
            'initialState' => $webcast->isEnabled() ? $webcast->buildStatePayload() : null,
        ]);
    }

    private function deriveWhipUrl(string $streamUrl): string
    {
        $url = trim($streamUrl);
        if ($url === '') {
            return 'https://live.quorixtech.eu/webrtc/live/whip';
        }

        // Example: https://live.quorixtech.eu/hls/live/index.m3u8 -> https://live.quorixtech.eu/webrtc/live/whip
        if (preg_match('#^(https?://[^/]+)/hls/(.+?)/index\.m3u8#i', $url, $m)) {
            return rtrim($m[1], '/') . '/webrtc/' . trim($m[2], '/') . '/whip';
        }

        // Example: https://live.quorixtech.eu/webrtc/live/ -> https://live.quorixtech.eu/webrtc/live/whip
        if (preg_match('#^(https?://[^/]+/webrtc/.+?)(?:/publish|/whip)?/?(?:\?.*)?$#i', $url, $m)) {
            return rtrim($m[1], '/') . '/whip';
        }

        return 'https://live.quorixtech.eu/webrtc/live/whip';
    }

    public function state(Request $request, WebcastService $webcast)
    {
        abort_unless($webcast->isEnabled(), 404);

        $viewerId = $request->query('v');

        return response()
            ->json($webcast->buildStatePayload(is_string($viewerId) ? $viewerId : null))
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function storeMessage(Request $request, WebcastService $webcast)
    {
        abort_unless($webcast->isEnabled(), 404);

        $cfg = $webcast->getConfig();
        $user = $request->user();
        $isHost = $user && method_exists($user, 'hasRole') && $user->hasRole('admin');

        if (! $cfg['chat_enabled'] && ! $isHost) {
            return response()->json([
                'message' => 'El chat está pausado temporalmente por el presentador.',
            ], 403);
        }

        // Silent honeypot for automated bots
        if (filled($request->input('website'))) {
            return response()->json(['ok' => true, 'message' => null], 201);
        }

        $validated = $request->validate([
            'author_name' => ['required', 'string', 'min:2', 'max:60'],
            'author_contact' => ['nullable', 'string', 'max:60'],
            'body' => ['required', 'string', 'min:1', 'max:500'],
        ], [
            'author_name.required' => 'Escribe tu nombre para comentar.',
            'author_name.min' => 'Escribe al menos 2 letras en tu nombre.',
            'body.required' => 'Escribe un comentario o pregunta antes de enviar.',
            'body.max' => 'El mensaje puede tener máximo 500 caracteres.',
        ]);

        $authorName = trim(preg_replace('/\s+/', ' ', $validated['author_name']));
        $authorContact = trim((string) ($validated['author_contact'] ?? ''));
        $body = trim($validated['body']);

        if ($authorName === '' || $body === '') {
            return response()->json(['message' => 'Completa tu nombre y mensaje.'], 422);
        }

        $msg = WebcastMessage::create([
            'author_name' => $authorName,
            'author_contact' => $authorContact !== '' ? $authorContact : null,
            'body' => $body,
            'is_host' => $isHost,
            'is_pinned' => false,
            'is_hidden' => false,
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'ok' => true,
            'message' => $msg->toPublicArray(),
        ], 201);
    }

    public function edit(WebcastService $webcast)
    {
        $config = $webcast->getConfig();
        $tvLiveUrl = trim((string) Setting::get('tv_display_live_url', ''));
        $messages = WebcastMessage::visible()
            ->orderByDesc('id')
            ->limit(100)
            ->get();

        return view('settings.webcast', [
            'config' => $config,
            'tvLiveUrl' => $tvLiveUrl,
            'webcastUrl' => route('webcast.show'),
            'messages' => $messages,
        ]);
    }

    public function update(Request $request, WebcastService $webcast)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'title' => ['nullable', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:240'],
            'stream_url' => ['nullable', 'url:http,https', 'max:500'],
            'is_live' => ['nullable', 'boolean'],
            'chat_enabled' => ['nullable', 'boolean'],
            'welcome_message' => ['nullable', 'string', 'max:300'],
            'cta_label' => ['nullable', 'string', 'max:80'],
            'cta_url' => ['nullable', 'url:http,https', 'max:500'],
        ], [
            'stream_url.url' => 'La URL del video debe empezar por https:// o http://',
            'cta_url.url' => 'El enlace del botón debe empezar por https:// o http:// (ej. https://wa.me/58412...)',
        ]);

        $webcast->saveConfig([
            'enabled' => $request->boolean('enabled'),
            'title' => $validated['title'] ?? '',
            'subtitle' => $validated['subtitle'] ?? '',
            'stream_url' => $validated['stream_url'] ?? '',
            'is_live' => $request->boolean('is_live'),
            'chat_enabled' => $request->boolean('chat_enabled'),
            'welcome_message' => $validated['welcome_message'] ?? '',
            'cta_label' => $validated['cta_label'] ?? '',
            'cta_url' => $validated['cta_url'] ?? '',
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'settings.webcast.update',
            'entity_type' => 'setting',
            'description' => 'Actualización de configuración de Sala Webcast',
            'data_after' => [
                'enabled' => $request->boolean('enabled'),
                'is_live' => $request->boolean('is_live'),
                'chat_enabled' => $request->boolean('chat_enabled'),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()
            ->route('settings.webcast.edit')
            ->with('success', 'Configuración de Sala Webcast guardada. Los asistentes verán los cambios en pocos segundos.');
    }

    public function pinMessage(Request $request, WebcastMessage $message)
    {
        $nextPinned = ! $message->is_pinned;

        if ($nextPinned) {
            WebcastMessage::where('is_pinned', true)->update(['is_pinned' => false]);
        }

        $message->update(['is_pinned' => $nextPinned]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'is_pinned' => $nextPinned]);
        }

        return redirect()->route('settings.webcast.edit')
            ->with('success', $nextPinned ? 'Comentario fijado en la parte superior del chat.' : 'Comentario desfijado.');
    }

    public function hideMessage(Request $request, WebcastMessage $message)
    {
        $message->update([
            'is_hidden' => true,
            'is_pinned' => false,
        ]);

        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->route('settings.webcast.edit')
            ->with('success', 'Comentario ocultado del chat.');
    }

    public function clearMessages(Request $request)
    {
        WebcastMessage::where('is_hidden', false)->update([
            'is_hidden' => true,
            'is_pinned' => false,
        ]);

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'webcast.messages.clear',
            'entity_type' => 'webcast_message',
            'description' => 'Limpieza del chat de Sala Webcast para nuevo evento',
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()->route('settings.webcast.edit')
            ->with('success', 'Chat limpiado. Listo para comenzar un nuevo evento.');
    }
}
