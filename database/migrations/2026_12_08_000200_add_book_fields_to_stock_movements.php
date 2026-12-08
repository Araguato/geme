<?php

use App\Services\InventoryBook\MovementClassifier;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Libro de entradas y salidas de inventario: categoría fija de cada movimiento y nota
 * libre. Los movimientos existentes se clasifican una sola vez (las transferencias
 * antiguas se reconocen por su salida con depósito destino y su entrada gemela).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->string('category', 30)->nullable()->after('reason');
            $table->string('notes', 255)->nullable()->after('category');
            $table->index(['movement_date', 'product_id']);
            $table->index('category');
        });

        // Entradas gemelas de transferencias antiguas (misma fecha, producto y motivo)
        $transferIns = [];
        $outs = DB::table('stock_movements')->whereNotNull('to_warehouse_id')->where('type', 'out')->get();
        foreach ($outs as $out) {
            $twin = DB::table('stock_movements')
                ->where('product_id', $out->product_id)
                ->where('type', 'in')
                ->where('warehouse_id', $out->to_warehouse_id)
                ->where('reason', $out->reason)
                ->where('reference_type', 'manual_adjustment')
                ->whereBetween('id', [$out->id + 1, $out->id + 3])
                ->value('id');
            if ($twin) {
                $transferIns[] = $twin;
            }
        }

        DB::table('stock_movements')->orderBy('id')->chunkById(500, function ($rows) use ($transferIns) {
            foreach ($rows as $row) {
                $category = in_array($row->id, $transferIns, true)
                    ? 'transferencia'
                    : MovementClassifier::categorize((array) $row);
                DB::table('stock_movements')->where('id', $row->id)->update(['category' => $category]);
            }
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table) {
            $table->dropIndex(['movement_date', 'product_id']);
            $table->dropIndex(['category']);
            $table->dropColumn(['category', 'notes']);
        });
    }
};
