<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * 1. Elimina las ubicaciones de ejemplo que sembraba LocationSeeder en instalaciones nuevas
 *    (A-3-12, C-5, VITRINA-P, B-2, A-1) únicamente si no están usadas en productos, stock o ventas.
 * 2. Si la instalación tiene un único depósito activo (p. ej. Almacén principal), lo asigna a las
 *    ubicaciones de venta que quedaron sin depósito para evitar el aviso en el TPV.
 */
return new class extends Migration
{
    private const DEMO_LOCATION_CODES = ['A-3-12', 'C-5', 'VITRINA-P', 'B-2', 'A-1'];

    public function up(): void
    {
        DB::transaction(function () {
            $mainId = DB::table('warehouses')->where('code', 'MAIN')->value('id');

            if ($mainId) {
                $demoLocationIds = DB::table('locations')
                    ->where('warehouse_id', $mainId)
                    ->whereIn('code', self::DEMO_LOCATION_CODES)
                    ->pluck('id');

                foreach ($demoLocationIds as $locationId) {
                    $inUse = DB::table('products')->where('location_id', $locationId)->exists()
                        || DB::table('stock_items')->where('location_id', $locationId)->exists()
                        || DB::table('stock_movements')->where('location_id', $locationId)->exists()
                        || DB::table('order_items')->where('location_id', $locationId)->exists();

                    if (!$inUse) {
                        DB::table('locations')->where('id', $locationId)->delete();
                    }
                }
            }

            $activeWarehouseIds = DB::table('warehouses')
                ->where('is_active', true)
                ->pluck('id');

            if ($activeWarehouseIds->count() === 1) {
                DB::table('sales_locations')
                    ->whereNull('warehouse_id')
                    ->update([
                        'warehouse_id' => $activeWarehouseIds->first(),
                        'updated_at' => now(),
                    ]);
            }
        });
    }

    public function down(): void
    {
        // Migración de limpieza de datos: no se revierte.
    }
};
