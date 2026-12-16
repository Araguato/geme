<?php

namespace App\Services;

use App\Models\ExchangeRate;
use App\Models\Setting;
use Carbon\Carbon;
use Carbon\CarbonPeriod;

class ExchangeRateService
{
    public static function getRateForDate($date): float
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        $rate = ExchangeRate::query()
            ->whereDate('rate_date', '<=', $day)
            ->orderByDesc('rate_date')
            ->value('bs_per_usd');

        if (!is_null($rate)) {
            return (float) $rate;
        }

        return (float) Setting::get('bcv_rate', 0);
    }

    public static function getDailyRates(string $dateFrom, string $dateTo): array
    {
        $from = Carbon::parse($dateFrom)->startOfDay();
        $to = Carbon::parse($dateTo)->startOfDay();

        $rates = ExchangeRate::query()
            ->whereDate('rate_date', '<=', $to->toDateString())
            ->orderBy('rate_date')
            ->get(['rate_date', 'bs_per_usd']);

        $lastKnown = null;
        $ratesByDate = [];
        foreach ($rates as $row) {
            $key = $row->rate_date->toDateString();
            $ratesByDate[$key] = (float) $row->bs_per_usd;
            // Tasa vigente al empezar el rango: la última publicada antes de $from
            if ($key < $from->toDateString()) {
                $lastKnown = (float) $row->bs_per_usd;
            }
        }

        $period = CarbonPeriod::create($from, $to);
        $out = [];
        foreach ($period as $day) {
            $key = $day->toDateString();
            if (array_key_exists($key, $ratesByDate)) {
                $lastKnown = $ratesByDate[$key];
            }
            if (is_null($lastKnown)) {
                $lastKnown = (float) Setting::get('bcv_rate', 0);
            }
            $out[$key] = (float) $lastKnown;
        }

        return $out;
    }

    /**
     * Devuelve el registro más reciente en exchange_rates con fecha <= $date, o null si no hay ninguno.
     */
    public static function getRecordForDate($date): ?ExchangeRate
    {
        $day = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return ExchangeRate::query()
            ->whereDate('rate_date', '<=', $day)
            ->orderByDesc('rate_date')
            ->first();
    }

    /**
     * Sincroniza Setting::bcv_rate (tasa vigente del TPV) con la tasa más reciente <= hoy.
     * Devuelve true si la fecha editada/guardada ($referenceDate) quedó como tasa vigente actual.
     */
    public static function syncCurrentSetting(?string $referenceDate = null, $referenceValue = null): bool
    {
        $today = Carbon::now()->toDateString();
        $latestEffective = self::getRecordForDate($today);

        if ($latestEffective) {
            $isReferenceCurrent = $referenceDate !== null
                && $latestEffective->rate_date->toDateString() === $referenceDate;

            $effectiveValue = ($isReferenceCurrent && $referenceValue !== null)
                ? $referenceValue
                : $latestEffective->bs_per_usd;

            Setting::set('bcv_rate', $effectiveValue);

            return $isReferenceCurrent;
        }

        if ($referenceValue !== null && (float) Setting::get('bcv_rate', 0) <= 0) {
            Setting::set('bcv_rate', $referenceValue);

            return true;
        }

        return false;
    }
}
