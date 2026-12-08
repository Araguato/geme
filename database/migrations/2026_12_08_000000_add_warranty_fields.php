<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Garantía por producto (o por categoría como valor por defecto) y copia en cada línea
 * de venta: la garantía vendida no cambia si después se edita el producto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('prep_area');
        });

        Schema::table('products', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('is_price_change_allowed');
            $table->boolean('requires_serial')->default(false)->after('warranty_months');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('location_id');
            $table->date('warranty_until')->nullable()->after('warranty_months');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['warranty_months', 'warranty_until']);
        });
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['warranty_months', 'requires_serial']);
        });
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('warranty_months');
        });
    }
};
