<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('idempotency_key')->unique();
            $table->string('channel');
            $table->string('recipient');
            $table->text('message');
            $table->string('priority');
            $table->string('status');
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index('recipient');
            $table->index('status');
            $table->index('priority');
            $table->index(['recipient', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
