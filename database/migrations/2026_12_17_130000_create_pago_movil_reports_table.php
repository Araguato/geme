<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pago_movil_reports')) {
            return;
        }

        Schema::create('pago_movil_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->cascadeOnDelete();
            $table->string('status', 20)->default('pending')->index(); // pending, verified, rejected
            $table->string('verifier_driver', 30)->default('manual');
            $table->string('payer_bank', 4);
            $table->string('payer_document', 20);
            $table->string('payer_phone', 30);
            $table->string('reference', 40)->index();
            $table->date('payment_date');
            $table->decimal('amount_bs', 14, 2);
            $table->decimal('exchange_rate', 18, 6)->nullable();
            $table->decimal('amount_usd', 12, 2)->nullable();
            $table->foreignId('payment_id')->nullable()->constrained('payments')->nullOnDelete();
            $table->string('notes', 500)->nullable();
            $table->string('verifier_message', 255)->nullable();
            $table->json('verifier_payload')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pago_movil_reports');
    }
};
