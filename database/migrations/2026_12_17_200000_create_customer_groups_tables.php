<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Grupos / etiquetas manuales de clientes para campañas de Marketing y WhatsApp.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('color', 20)->default('primary');
            $table->string('description', 255)->nullable();
            $table->timestamps();
        });

        Schema::create('customer_group_party', function (Blueprint $table) {
            $table->foreignId('customer_group_id')->constrained('customer_groups')->cascadeOnDelete();
            $table->foreignId('party_id')->constrained('parties')->cascadeOnDelete();
            $table->primary(['customer_group_id', 'party_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_group_party');
        Schema::dropIfExists('customer_groups');
    }
};
