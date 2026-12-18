<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_product_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('supplier_id')->constrained('suppliers')->cascadeOnDelete();
            $table->string('supplier_code', 60)->nullable();
            $table->string('supplier_description_norm', 255);
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->string('unit', 20)->nullable();
            $table->decimal('unit_factor', 12, 4)->default(1);
            $table->unsignedInteger('times_used')->default(1);
            $table->timestamps();

            $table->index(['supplier_id', 'supplier_code'], 'spa_supplier_code_idx');
            $table->index(['supplier_id', 'supplier_description_norm'], 'spa_supplier_desc_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_product_aliases');
    }
};
