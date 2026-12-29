<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webcast_messages', function (Blueprint $table) {
            $table->id();
            $table->string('author_name', 60);
            $table->string('author_contact', 60)->nullable();
            $table->string('body', 500);
            $table->boolean('is_host')->default(false);
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_hidden')->default(false);
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['is_hidden', 'id']);
            $table->index(['is_pinned', 'is_hidden']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webcast_messages');
    }
};
