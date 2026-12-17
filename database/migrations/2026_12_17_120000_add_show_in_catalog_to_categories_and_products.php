<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories') && !Schema::hasColumn('categories', 'show_in_catalog')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->boolean('show_in_catalog')->default(true)->after('is_active');
            });
        }

        if (Schema::hasTable('products') && !Schema::hasColumn('products', 'show_in_catalog')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('show_in_catalog')->default(true)->after('is_active');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'show_in_catalog')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('show_in_catalog');
            });
        }

        if (Schema::hasTable('categories') && Schema::hasColumn('categories', 'show_in_catalog')) {
            Schema::table('categories', function (Blueprint $table) {
                $table->dropColumn('show_in_catalog');
            });
        }
    }
};
