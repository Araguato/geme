<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Lee y cachea titulares de fuentes abiertas fiables (RSS/Atom) en español
 * sobre Ciberseguridad, Internet, Redes e IA para mostrarlos en la Pantalla Smart TV (/tv).
 *
 * - Caché de 2 horas (más copia de respaldo 48 h si un feed falla).
 * - Parseo XML seguro (LIBXML_NONET, sin entidades externas / XXE).
 * - Sanitización de texto y recorte limpio optimizado para lectura en TV 32".
 */
class TvNewsFeedService
{
    public const CACHE_TTL_SECONDS = 7200; // 2 horas
    public const STALE_TTL_SECONDS = 172800; // 48 horas respaldo offline

    /**
     * Fuentes abiertas verificadas en español agrupadas por temática.
     *
     * @return array<string, array{name: string, topic: string, url: string}>
     */
    public static function catalog(): array
    {
        return [
            'muyseguridad' => [
                'name' => 'MuySeguridad',
                'topic' => 'cyber',
                'url' => 'https://www.muyseguridad.net/feed/',
            ],
            'hispasec' => [
                'name' => 'Hispasec · Una-al-día',
                'topic' => 'cyber',
                'url' => 'https://unaaldia.hispasec.com/feed',
            ],
            'seguinfo' => [
                'name' => 'Segu-Info',
                'topic' => 'cyber',
                'url' => 'https://blog.segu-info.com.ar/feeds/posts/default?alt=rss',
            ],
            'redeszone' => [
                'name' => 'RedesZone',
                'topic' => 'tech_news',
                'url' => 'https://www.redeszone.net/feed/',
            ],
            'genbeta' => [
                'name' => 'Genbeta',
                'topic' => 'tech_news',
                'url' => 'https://www.genbeta.com/index.xml',
            ],
            'xataka' => [
                'name' => 'Xataka',
                'topic' => 'tech_news',
                'url' => 'https://www.xataka.com/index.xml',
            ],
        ];
    }

    public static function validSourceKeys(): array
    {
        return array_keys(self::catalog());
    }

    /**
     * Obtiene artículos recientes para una temática ('cyber' o 'tech_news') filtrando por fuentes activas.
     *
     * @param  array<int, string>  $enabledSources
     * @return array<int, array{source: string, title: string, summary: string, date_label: string}>
     */
    public function fetchForTopic(string $topic, array $enabledSources, int $limit = 8): array
    {
        $catalog = self::catalog();
        $sources = array_filter(
            $catalog,
            fn (array $meta, string $key) => $meta['topic'] === $topic && in_array($key, $enabledSources, true),
            ARRAY_FILTER_USE_BOTH
        );

        if (empty($sources)) {
            return [];
        }

        // Recoge hasta 4 titulares recientes por fuente y los intercala para variedad
        $perSource = [];
        foreach ($sources as $key => $meta) {
            $items = $this->fetchSingleSource($key, $meta);
            if (! empty($items)) {
                $perSource[] = array_slice($items, 0, 4);
            }
        }

        $merged = [];
        $seenTitles = [];
        $round = 0;
        while (count($merged) < $limit && $round < 5) {
            $added = false;
            foreach ($perSource as $list) {
                if (isset($list[$round])) {
                    $item = $list[$round];
                    $norm = mb_strtolower($item['title']);
                    if (! isset($seenTitles[$norm])) {
                        $seenTitles[$norm] = true;
                        $merged[] = $item;
                        $added = true;
                        if (count($merged) >= $limit) {
                            break;
                        }
                    }
                }
            }
            if (! $added) {
                break;
            }
            $round++;
        }

        return $merged;
    }

    public function clearCache(): void
    {
        foreach (self::validSourceKeys() as $key) {
            Cache::forget("tv_news_feed_v1_{$key}");
        }
    }

    /**
     * @param  array{name: string, topic: string, url: string}  $meta
     * @return array<int, array{source: string, title: string, summary: string, date_label: string}>
     */
    private function fetchSingleSource(string $key, array $meta): array
    {
        $cacheKey = "tv_news_feed_v1_{$key}";
        $staleKey = "tv_news_feed_stale_v1_{$key}";

        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        try {
            $response = Http::timeout(5)
                ->connectTimeout(3)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; GEME-SmartTV/1.0)',
                    'Accept' => 'application/rss+xml, application/atom+xml, application/xml, text/xml',
                ])
                ->get($meta['url']);

            if ($response->successful()) {
                $body = (string) $response->body();
                if ($body !== '' && strlen($body) <= 2_000_000) {
                    $parsed = $this->parseFeedXml($body, $meta['name']);
                    if (! empty($parsed)) {
                        Cache::put($cacheKey, $parsed, self::CACHE_TTL_SECONDS);
                        Cache::put($staleKey, $parsed, self::STALE_TTL_SECONDS);

                        return $parsed;
                    }
                }
            }
        } catch (\Throwable) {
            // Silencioso: intenta respaldo en caché stale para nunca afectar /tv
        }

        // Cachear fallo temporal 10 minutos para no reintentar cada 30s si una fuente externa cae
        $stale = Cache::get($staleKey);
        if (is_array($stale) && ! empty($stale)) {
            Cache::put($cacheKey, $stale, 600);

            return $stale;
        }

        Cache::put($cacheKey, [], 600);

        return [];
    }

    /**
     * Parsea XML RSS 2.0 o Atom de forma segura (sin entidades externas ni red).
     *
     * @return array<int, array{source: string, title: string, summary: string, date_label: string}>
     */
    public function parseFeedXml(string $xml, string $sourceName): array
    {
        $prev = libxml_use_internal_errors(true);
        try {
            $root = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
            if ($root === false) {
                return [];
            }

            $items = [];

            // RSS 2.0: <rss><channel><item>
            if (isset($root->channel->item)) {
                foreach ($root->channel->item as $entry) {
                    $parsed = $this->normalizeEntry(
                        (string) ($entry->title ?? ''),
                        (string) ($entry->description ?? ''),
                        (string) ($entry->pubDate ?? ''),
                        $sourceName
                    );
                    if ($parsed !== null) {
                        $items[] = $parsed;
                    }
                    if (count($items) >= 6) {
                        break;
                    }
                }

                return $items;
            }

            // Atom: <feed><entry>
            $namespaces = $root->getNamespaces(true);
            $atomNs = $namespaces[''] ?? 'http://www.w3.org/2005/Atom';
            $children = $root->children($atomNs);
            if (isset($children->entry)) {
                foreach ($children->entry as $entry) {
                    $e = $entry->children($atomNs);
                    $summary = (string) ($e->summary ?? '');
                    if ($summary === '') {
                        $summary = (string) ($e->content ?? '');
                    }
                    $dateStr = (string) ($e->updated ?? $e->published ?? '');
                    $parsed = $this->normalizeEntry(
                        (string) ($e->title ?? ''),
                        $summary,
                        $dateStr,
                        $sourceName
                    );
                    if ($parsed !== null) {
                        $items[] = $parsed;
                    }
                    if (count($items) >= 6) {
                        break;
                    }
                }
            }

            return $items;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
    }

    private function normalizeEntry(string $rawTitle, string $rawSummary, string $rawDate, string $sourceName): ?array
    {
        $title = $this->cleanText($rawTitle);
        if ($title === '' || mb_strlen($title) < 12) {
            return null;
        }

        $summary = $this->cleanText($rawSummary);
        // Quitar prefijos típicos tipo "La entrada X apareció primero en..."
        $summary = preg_replace('/\b(La entrada|El art[ií]culo)\s+.+?\s+(se public[oó]|apareci[oó])\s+primero\s+en.+$/iu', '', $summary) ?? $summary;
        $summary = trim($summary);

        if ($summary === '' || mb_strtolower($summary) === mb_strtolower($title)) {
            $summary = 'Actualidad verificada en tecnología y seguridad digital.';
        }

        $title = $this->truncateWords($title, 88);
        $summary = $this->truncateWords($summary, 145);

        $dateLabel = 'ACTUALIDAD';
        if (trim($rawDate) !== '') {
            try {
                $dt = Carbon::parse($rawDate)->timezone('America/Caracas');
                $today = now('America/Caracas');
                if ($dt->isSameDay($today)) {
                    $dateLabel = 'HOY';
                } elseif ($dt->isSameDay($today->copy()->subDay())) {
                    $dateLabel = 'AYER';
                } else {
                    $months = [1 => 'ENE', 2 => 'FEB', 3 => 'MAR', 4 => 'ABR', 5 => 'MAY', 6 => 'JUN', 7 => 'JUL', 8 => 'AGO', 9 => 'SEP', 10 => 'OCT', 11 => 'NOV', 12 => 'DIC'];
                    $dateLabel = $dt->day . ' ' . ($months[(int) $dt->month] ?? '');
                }
            } catch (\Throwable) {
                $dateLabel = 'ACTUALIDAD';
            }
        }

        return [
            'source' => $sourceName,
            'title' => $title,
            'summary' => $summary,
            'date_label' => $dateLabel,
        ];
    }

    private function cleanText(string $text): string
    {
        $decoded = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = preg_replace('/\s+/u', ' ', $decoded) ?? $decoded;

        return trim($decoded);
    }

    private function truncateWords(string $text, int $maxChars): string
    {
        if (mb_strlen($text) <= $maxChars) {
            return $text;
        }
        $cut = mb_substr($text, 0, $maxChars - 1);
        $lastSpace = mb_strrpos($cut, ' ');
        if ($lastSpace !== false && $lastSpace > (int) ($maxChars * 0.6)) {
            $cut = mb_substr($cut, 0, $lastSpace);
        }

        return rtrim($cut, " ,.;:-") . '…';
    }
}
