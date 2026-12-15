<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compra según soporte: qué papel entregó el proveedor.
 * El inventario entra siempre; solo la factura entra al libro de compras fiscal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->string('support_type', 20)->default('factura')->after('doc_type');
        });
    }

    public function down(): void
    {
        Schema::table('supplier_invoices', function (Blueprint $table) {
            $table->dropColumn('support_type');
        });
    }
};
