<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class BcvSyncService
{
    public const DOLARAPI_CURRENT_URL = 'https://ve.dolarapi.com/v1/dolares/oficial';
    public const DOLARAPI_HISTORY_URL = 'https://ve.dolarapi.com/v1/historicos/dolares/oficial';
    public const DOLARVZLA_CURRENT_URL = 'https://rates.dolarvzla.com/bcv/current.json';

    public const AUTO_SYNC_SETTING = 'bcv_auto_sync';
    public const LAST_SYNC_AT_SETTING = 'bcv_last_sync_at';
    public const LAST_SYNC_SOURCE_SETTING = 'bcv_last_sync_source';
    public const LAST_SYNC_ERROR_SETTING = 'bcv_last_sync_error';

    public static function isAutoSyncEnabled(): bool
    {
        return filter_var(Setting::get(self::AUTO_SYNC_SETTING, '1'), FILTER_VALIDATE_BOOL);
    }

    /**
     * Consulta la tasa oficial vigente del BCV (DolarApi con respaldo DolarVZLA)
     * y actualiza exchange_rates + Setting::bcv_rate sin pisar ediciones manuales.
     *
     * @return array{ok: bool, date?: string, rate?: float, source?: string, skipped_manual?: bool, error?: string}
     */
    public static function syncCurrent(bool $forceOverwriteManual = false): array
    {
        $entries = null;
        $provider = null;
        $errors = [];

        // 1. Fuente principal: DolarApi Venezuela (tasa oficial BCV)
        try {
            $response = Http::timeout(4)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'GEME-BCV-Sync/1.0'])
                ->get(self::DOLARAPI_CURRENT_URL);

            if ($response->successful()) {
                $json = $response->json();
                $rate = isset($json['promedio']) ? (float) $json['promedio'] : 0.0;
                $rawDate = $json['fechaActualizacion'] ?? $json['fecha'] ?? null;
                $date = self::extractDate($rawDate);

                if ($rate > 0 && $date !== null) {
                    $entries = [['date' => $date, 'rate' => $rate]];
                    $provider = 'dolarapi';
                } else {
                    $errors[] = 'DolarApi devolvió datos incompletos';
                }
            } else {
                $errors[] = 'DolarApi HTTP ' . $response->status();
            }
        } catch (\Throwable $e) {
            $errors[] = 'DolarApi: ' . $e->getMessage();
        }

        // 2. Respaldo: DolarVZLA CDN (incluye tasa actual y anterior)
        if ($entries === null) {
            try {
                $response = Http::timeout(4)
                    ->acceptJson()
                    ->withHeaders(['User-Agent' => 'GEME-BCV-Sync/1.0'])
                    ->get(self::DOLARVZLA_CURRENT_URL);

                if ($response->successful()) {
                    $json = $response->json();
                    $parsed = [];
                    foreach (['previous', 'current'] as $slot) {
                        $row = $json[$slot] ?? null;
                        if (is_array($row)) {
                            $rate = isset($row['usd']) ? (float) $row['usd'] : 0.0;
                            $date = self::extractDate($row['date'] ?? null);
                            if ($rate > 0 && $date !== null) {
                                $parsed[] = ['date' => $date, 'rate' => $rate];
                            }
                        }
                    }

                    if (!empty($parsed)) {
                        $entries = $parsed;
                        $provider = 'dolarvzla';
                    } else {
                        $errors[] = 'DolarVZLA devolvió datos incompletos';
                    }
                } else {
                    $errors[] = 'DolarVZLA HTTP ' . $response->status();
                }
            } catch (\Throwable $e) {
                $errors[] = 'DolarVZLA: ' . $e->getMessage();
            }
        }

        if ($entries === null) {
            $errorMsg = implode(' | ', $errors) ?: 'No se pudo consultar la tasa BCV.';
            self::recordError($errorMsg);

            return ['ok' => false, 'error' => $errorMsg];
        }

        $lastDate = null;
        $lastRate = null;
        $skippedManual = false;

        foreach ($entries as $entry) {
            $status = self::upsertRate($entry['date'], $entry['rate'], $provider, $forceOverwriteManual);
            if ($status === 'skipped_manual') {
                $skippedManual = true;
            }
            $lastDate = $entry['date'];
            $lastRate = $entry['rate'];
        }

        ExchangeRateService::syncCurrentSetting();
        self::recordSuccess($provider);

        return [
            'ok' => true,
            'date' => $lastDate,
            'rate' => $lastRate,
            'source' => $provider,
            'skipped_manual' => $skippedManual,
        ];
    }

    /**
     * Importa el histórico diario oficial del BCV desde DolarApi (últimos $days días).
     *
     * @return array{ok: bool, imported?: int, updated?: int, skipped_manual?: int, latest_date?: ?string, latest_rate?: ?float, error?: string}
     */
    public static function syncHistory(int $days = 365, bool $forceOverwriteManual = false): array
    {
        $days = max(7, min(1825, $days));
        $cutoff = Carbon::now()->subDays($days)->toDateString();

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'GEME-BCV-Sync/1.0'])
                ->get(self::DOLARAPI_HISTORY_URL);

            if (!$response->successful()) {
                $errorMsg = 'Histórico DolarApi HTTP ' . $response->status();
                self::recordError($errorMsg);

                return ['ok' => false, 'error' => $errorMsg];
            }

            $rows = $response->json();
            if (!is_array($rows)) {
                $errorMsg = 'Formato inesperado en histórico DolarApi.';
                self::recordError($errorMsg);

                return ['ok' => false, 'error' => $errorMsg];
            }
        } catch (\Throwable $e) {
            $errorMsg = 'Histórico DolarApi: ' . $e->getMessage();
            self::recordError($errorMsg);

            return ['ok' => false, 'error' => $errorMsg];
        }

        $imported = 0;
        $updated = 0;
        $skippedManual = 0;
        $latestDate = null;
        $latestRate = null;

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $date = self::extractDate($row['fecha'] ?? null);
            $rate = isset($row['promedio']) ? (float) $row['promedio'] : 0.0;
            if ($date === null || $rate <= 0 || $date < $cutoff) {
                continue;
            }

            $status = self::upsertRate($date, $rate, 'dolarapi', $forceOverwriteManual);
            if ($status === 'created') {
                $imported++;
            } elseif ($status === 'updated') {
                $updated++;
            } else {
                $skippedManual++;
            }

            if ($latestDate === null || $date >= $latestDate) {
                $latestDate = $date;
                $latestRate = $rate;
            }
        }

        if ($latestDate === null) {
            // Si el histórico no devolvió filas recientes, intentar al menos la tasa vigente
            return self::syncCurrent($forceOverwriteManual);
        }

        ExchangeRateService::syncCurrentSetting();
        self::recordSuccess('dolarapi_history');

        return [
            'ok' => true,
            'imported' => $imported,
            'updated' => $updated,
            'skipped_manual' => $skippedManual,
            'latest_date' => $latestDate,
            'latest_rate' => $latestRate,
        ];
    }

    /**
     * Sincronización automática ligera pensada para entornos sin cron (como CapRover).
     * Usa caché para no consultar más de una vez cada $intervalMinutes minutos y falla en silencio.
     */
    public static function syncIfStale(int $intervalMinutes = 180, bool $allowInTests = false): void
    {
        if (!$allowInTests && app()->runningUnitTests()) {
            return;
        }

        if (Cache::has('bcv_auto_sync_cooldown')) {
            return;
        }

        try {
            if (!self::isAutoSyncEnabled()) {
                Cache::put('bcv_auto_sync_cooldown', true, now()->addMinutes(30));

                return;
            }

            $lastSyncRaw = Setting::get(self::LAST_SYNC_AT_SETTING, '');
            if ($lastSyncRaw) {
                $lastSync = Carbon::parse($lastSyncRaw);
                if ($lastSync->gt(now()->subMinutes($intervalMinutes))) {
                    Cache::put('bcv_auto_sync_cooldown', true, now()->addMinutes(30));

                    return;
                }
            }

            // Bloqueo corto para evitar múltiples llamadas concurrentes y reintentos inmediatos si no hay red
            if (!Cache::add('bcv_auto_sync_cooldown', true, now()->addMinutes(15))) {
                return;
            }

            // Si la tabla está vacía, poblar los últimos 180 días; si ya tiene datos, solo sincronizar hoy
            $result = ExchangeRate::count() === 0
                ? self::syncHistory(180)
                : self::syncCurrent();

            if ($result['ok'] ?? false) {
                Cache::put('bcv_auto_sync_cooldown', true, now()->addMinutes($intervalMinutes));
            }
        } catch (\Throwable $e) {
            Log::warning('BCV auto-sync skipped: ' . $e->getMessage());
        }
    }

    private static function upsertRate(string $date, float $rate, string $provider, bool $forceOverwriteManual): string
    {
        $existing = ExchangeRate::whereDate('rate_date', $date)->first();

        if ($existing) {
            if ($existing->source === 'manual' && !$forceOverwriteManual) {
                return 'skipped_manual';
            }

            $existing->update([
                'bs_per_usd' => $rate,
                'source' => 'bcv_' . $provider,
            ]);

            return 'updated';
        }

        ExchangeRate::create([
            'rate_date' => $date,
            'bs_per_usd' => $rate,
            'source' => 'bcv_' . $provider,
            'created_by' => null,
        ]);

        return 'created';
    }

    private static function extractDate($raw): ?string
    {
        if (!is_string($raw) || trim($raw) === '') {
            return null;
        }

        $trimmed = trim($raw);
        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $trimmed, $m)) {
            return $m[1];
        }

        try {
            return Carbon::parse($trimmed)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private static function recordSuccess(string $source): void
    {
        Setting::set(self::LAST_SYNC_AT_SETTING, now()->toIso8601String());
        Setting::set(self::LAST_SYNC_SOURCE_SETTING, $source);
        Setting::set(self::LAST_SYNC_ERROR_SETTING, '');
    }

    private static function recordError(string $error): void
    {
        Setting::set(self::LAST_SYNC_ERROR_SETTING, mb_substr($error, 0, 250));
        Log::warning('BCV sync error: ' . $error);
    }
}
