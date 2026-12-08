<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * En SQLite las tasas se guardaban como «AAAA-MM-DD 00:00:00». Se dejan como «AAAA-MM-DD»
 * para que la tasa del día se encuentre y que actualizarla dos veces el mismo día no falle.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('exchange_rates')->orderBy('id')->get(['id', 'rate_date'])->each(function ($row) {
            $day = substr((string) $row->rate_date, 0, 10);
            if ($day !== (string) $row->rate_date) {
                $clash = DB::table('exchange_rates')->where('rate_date', $day)->where('id', '!=', $row->id)->exists();
                if (!$clash) {
                    DB::table('exchange_rates')->where('id', $row->id)->update(['rate_date' => $day]);
                }
            }
        });
    }

    public function down(): void
    {
        // Sin reversión: el formato corto es válido en todos los motores
    }
};
