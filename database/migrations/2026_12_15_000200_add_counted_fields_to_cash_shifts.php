<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cierre de caja con esperado y diferencia: el cajero cuenta cada forma de pago,
 * GEME muestra lo esperado y guarda la diferencia. cash_bs se cuenta en bolívares.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->decimal('counted_cash', 12, 2)->nullable();
            $table->decimal('counted_cash_bs', 14, 2)->nullable();
            $table->decimal('counted_punto', 12, 2)->nullable();
            $table->decimal('counted_pagomovil', 12, 2)->nullable();
            $table->decimal('counted_cashea', 12, 2)->nullable();
            $table->decimal('counted_other', 12, 2)->nullable();
            $table->decimal('difference', 12, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('cash_shifts', function (Blueprint $table) {
            $table->dropColumn([
                'counted_cash', 'counted_cash_bs', 'counted_punto',
                'counted_pagomovil', 'counted_cashea', 'counted_other', 'difference',
            ]);
        });
    }
};
