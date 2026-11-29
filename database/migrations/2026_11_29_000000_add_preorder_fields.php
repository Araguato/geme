<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            // Pedidos web y encargos: datos del solicitante y seguimiento hasta la entrega
            $table->string('customer_document', 20)->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('ordered_at')->nullable()->comment('Fecha del pedido; created_at pasa a ser la de la venta al entregar');
            $table->timestamp('phone_confirmed_at')->nullable();
            $table->foreignId('phone_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('marketing_opt_in')->default(false);
        });

        Schema::table('payments', function (Blueprint $table) {
            // Datos del pagador (pago móvil / transferencia) y cobros recibidos en bolívares
            $table->string('payer_bank', 4)->nullable();
            $table->string('payer_document', 20)->nullable();
            $table->string('payer_phone', 20)->nullable();
            $table->decimal('amount_bs', 18, 2)->nullable();
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->foreignId('registered_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('registered_by');
            $table->dropColumn(['payer_bank', 'payer_document', 'payer_phone', 'amount_bs', 'exchange_rate']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('phone_confirmed_by');
            $table->dropColumn(['customer_document', 'due_date', 'ordered_at', 'phone_confirmed_at', 'marketing_opt_in']);
        });
    }
};
