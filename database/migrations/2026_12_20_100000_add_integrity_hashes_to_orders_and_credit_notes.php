<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (!Schema::hasColumn('orders', 'hash_anterior')) {
                $table->string('hash_anterior', 64)->nullable()->after('affected_document_number');
            }
            if (!Schema::hasColumn('orders', 'hash_actual')) {
                $table->string('hash_actual', 64)->nullable()->after('hash_anterior')->index();
            }
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            if (!Schema::hasColumn('credit_notes', 'hash_anterior')) {
                $table->string('hash_anterior', 64)->nullable()->after('affected_document_number');
            }
            if (!Schema::hasColumn('credit_notes', 'hash_actual')) {
                $table->string('hash_actual', 64)->nullable()->after('hash_anterior')->index();
            }
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $cols = array_values(array_filter(['hash_anterior', 'hash_actual'], fn ($c) => Schema::hasColumn('orders', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });

        Schema::table('credit_notes', function (Blueprint $table) {
            $cols = array_values(array_filter(['hash_anterior', 'hash_actual'], fn ($c) => Schema::hasColumn('credit_notes', $c)));
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
