<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duo_rooms', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('token', 64)->unique();
            $table->string('host_name', 40)->nullable();
            $table->string('guest_name', 40)->nullable();
            $table->json('host_signal')->nullable();
            $table->json('guest_signal')->nullable();
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->index(['token', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duo_rooms');
    }
};
