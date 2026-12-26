<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Category;
use App\Services\TvDisplayService;
use App\Services\TvNewsFeedService;
use Illuminate\Http\Request;

class TvDisplayController extends Controller
{
    public function show(TvDisplayService $tvService)
    {
        abort_unless($tvService->isEnabled(), 404);

        return view('tv.show', [
            'initialPayload' => $tvService->buildPayload(),
            'dataUrl' => route('tv.data'),
        ]);
    }

    public function data(TvDisplayService $tvService)
    {
        abort_unless($tvService->isEnabled(), 404);

        return response()
            ->json($tvService->buildPayload())
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    public function edit(TvDisplayService $tvService)
    {
        $categories = Category::where('is_active', true)
            ->where('show_in_catalog', true)
            ->withCount(['products' => fn ($q) => $q->sellable()->publicCatalog()->whereNull('parent_product_id')->where('price', '>', 0)])
            ->orderBy('name')
            ->get();

        $categoryGroups = $categories
            ->map(function (Category $cat) {
                if (preg_match('/^([^·\-\/|]+?)\s*[·\-\/|]\s*.+$/u', $cat->name, $m)) {
                    return ['prefix' => trim($m[1]), 'id' => $cat->id];
                }

                return null;
            })
            ->filter()
            ->groupBy('prefix')
            ->filter(fn ($items) => $items->count() >= 2)
            ->map(fn ($items) => $items->pluck('id')->values()->all())
            ->all();

        $config = $tvService->getConfig();

        return view('settings.tv', [
            'config' => $config,
            'categories' => $categories,
            'categoryGroups' => $categoryGroups,
            'newsCatalog' => TvNewsFeedService::catalog(),
            'tvUrl' => route('tv.show'),
        ]);
    }

    public function update(Request $request, TvDisplayService $tvService)
    {
        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'kicker' => ['nullable', 'string', 'max:120'],
            'title' => ['nullable', 'string', 'max:120'],
            'subtitle' => ['nullable', 'string', 'max:250'],
            'footer_cta' => ['nullable', 'string', 'max:250'],
            'category_ids' => ['nullable', 'array'],
            'category_ids.*' => ['integer', 'min:1'],
            'mode' => ['required', 'in:1,2,3'],
            'seconds' => ['required', 'integer', 'min:4', 'max:30'],
            'show_prices' => ['nullable', 'boolean'],
            'show_bs' => ['nullable', 'boolean'],
            'show_bcv_bar' => ['nullable', 'boolean'],
            'interludes_enabled' => ['nullable', 'boolean'],
            'interlude_every' => ['required', 'integer', 'min:2', 'max:20'],
            'topics' => ['nullable', 'array'],
            'topics.*' => ['in:' . implode(',', TvDisplayService::VALID_TOPICS)],
            'topic_weights' => ['nullable', 'array'],
            'topic_weights.*' => ['integer', 'min:1', 'max:4'],
            'news_sources' => ['nullable', 'array'],
            'news_sources.*' => ['in:' . implode(',', TvNewsFeedService::validSourceKeys())],
            'refresh_news_now' => ['nullable', 'boolean'],
            'zone' => ['required', 'in:' . implode(',', TvDisplayService::VALID_ZONES)],
            'weather_enabled' => ['nullable', 'boolean'],
            'custom_notices_text' => ['nullable', 'string', 'max:2000'],
            'live_enabled' => ['nullable', 'boolean'],
            'live_title' => ['nullable', 'string', 'max:120'],
            'live_subtitle' => ['nullable', 'string', 'max:220'],
            'live_url' => ['nullable', 'required_if:live_enabled,1', 'url:http,https', 'max:500'],
            'live_layout' => ['nullable', 'in:' . implode(',', TvDisplayService::VALID_LIVE_LAYOUTS)],
            'live_muted' => ['nullable', 'boolean'],
        ], [
            'live_url.required_if' => 'Indica la URL de la transmisión (ej. https://live.tudominio.eu/hls/live/index.m3u8) para activar el Modo En Vivo.',
        ]);

        $tvService->saveConfig([
            'enabled' => $request->boolean('enabled'),
            'kicker' => $validated['kicker'] ?? '',
            'title' => $validated['title'] ?? '',
            'subtitle' => $validated['subtitle'] ?? '',
            'footer_cta' => $validated['footer_cta'] ?? '',
            'category_ids' => $validated['category_ids'] ?? [],
            'mode' => (int) $validated['mode'],
            'seconds' => (int) $validated['seconds'],
            'show_prices' => $request->boolean('show_prices'),
            'show_bs' => $request->boolean('show_bs'),
            'show_bcv_bar' => $request->boolean('show_bcv_bar'),
            'interludes_enabled' => $request->boolean('interludes_enabled'),
            'interlude_every' => (int) $validated['interlude_every'],
            'topics' => $validated['topics'] ?? [],
            'topic_weights' => $validated['topic_weights'] ?? [],
            'news_sources' => $validated['news_sources'] ?? [],
            'zone' => $validated['zone'],
            'weather_enabled' => $request->boolean('weather_enabled'),
            'custom_notices_text' => $validated['custom_notices_text'] ?? '',
            'live_enabled' => $request->boolean('live_enabled'),
            'live_title' => $validated['live_title'] ?? '',
            'live_subtitle' => $validated['live_subtitle'] ?? '',
            'live_url' => $validated['live_url'] ?? '',
            'live_layout' => $validated['live_layout'] ?? 'lbar',
            'live_muted' => $request->boolean('live_muted'),
        ]);

        if ($request->boolean('refresh_news_now')) {
            app(TvNewsFeedService::class)->clearCache();
        }

        AuditLog::create([
            'user_id' => $request->user()->id,
            'action' => 'settings.tv.update',
            'entity_type' => 'setting',
            'description' => 'Actualización de configuración de Pantalla Smart TV',
            'data_after' => [
                'enabled' => $request->boolean('enabled'),
                'categories_count' => count($validated['category_ids'] ?? []),
                'zone' => $validated['zone'],
                'live_enabled' => $request->boolean('live_enabled'),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
        ]);

        return redirect()
            ->route('settings.tv.edit')
            ->with('success', 'Configuración de Pantalla Smart TV guardada. El televisor aplicará los cambios automáticamente.');
    }
}
