<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cierre mensual del libro de entradas y salidas: copia congelada del mes con su huella
 * SHA-256. Al consultarlo se recalcula y se compara: si alguien alteró movimientos de
 * un mes cerrado, la verificación lo muestra.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_book_closures', function (Blueprint $table) {
            $table->id();
            $table->string('period', 7)->index(); // AAAA-MM
            $table->longText('snapshot');
            $table->string('hash', 64);
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->useCurrent();
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reopened_at')->nullable();
            $table->string('reopen_reason')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_book_closures');
    }
};
