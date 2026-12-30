<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print3d_printers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('technology', 20)->default('fdm'); // fdm | resin
            $table->decimal('purchase_price', 12, 2)->default(0);
            $table->unsignedSmallInteger('amortization_months')->default(24);
            $table->decimal('daily_usage_hours', 6, 2)->default(6);
            $table->unsignedInteger('power_watts')->default(120);
            $table->decimal('monthly_maintenance', 12, 2)->default(5);
            $table->decimal('default_failure_percent', 5, 2)->default(12);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print3d_printers');
    }
};
