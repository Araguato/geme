<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seriales/IMEI vendidos y casos de garantía (RMA) con su historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rma_cases', function (Blueprint $table) {
            $table->id();
            $table->string('number')->unique();
            $table->string('status', 20)->default('received')->index();

            // Venta de origen (opcional: puede llegar un equipo sin venta registrada)
            $table->foreignId('order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->foreignId('order_item_id')->nullable()->constrained('order_items')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_name');
            $table->string('serial', 100)->nullable()->index();
            $table->decimal('quantity', 12, 3)->default(1);

            // Cliente
            $table->foreignId('customer_party_id')->nullable()->constrained('parties')->nullOnDelete();
            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 50)->nullable();

            // Garantía al momento de recibir
            $table->string('warranty_status', 20); // in_warranty | expired | no_warranty | unknown
            $table->date('warranty_until')->nullable();

            $table->text('failure_description');
            $table->text('received_condition')->nullable(); // estado físico y accesorios entregados
            $table->text('diagnosis')->nullable();

            // Proveedor
            $table->foreignId('supplier_id')->nullable()->constrained('suppliers')->nullOnDelete();
            $table->timestamp('supplier_sent_at')->nullable();
            $table->string('supplier_reference')->nullable();
            $table->timestamp('supplier_returned_at')->nullable();
            $table->string('supplier_result', 20)->nullable(); // repaired | replaced | credited | rejected
            $table->decimal('supplier_credit_amount', 12, 2)->nullable();

            // Resolución para el cliente
            $table->string('resolution', 20)->nullable(); // repair | replace | refund | rejected
            $table->text('resolution_notes')->nullable();
            $table->string('defective_disposition', 20)->nullable(); // scrap | restock
            $table->string('replacement_serial', 100)->nullable();
            $table->decimal('refund_amount', 12, 2)->nullable();
            $table->foreignId('credit_note_id')->nullable()->constrained('credit_notes')->nullOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('rma_case_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('rma_case_id')->constrained('rma_cases')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('order_item_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_item_id')->constrained('order_items')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('serial', 100);
            $table->string('status', 20)->default('sold'); // sold | returned | replaced
            $table->foreignId('rma_case_id')->nullable()->constrained('rma_cases')->nullOnDelete();
            $table->timestamps();

            $table->index(['product_id', 'serial']);
            $table->index('serial');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('order_item_serials');
        Schema::dropIfExists('rma_case_events');
        Schema::dropIfExists('rma_cases');
    }
};
