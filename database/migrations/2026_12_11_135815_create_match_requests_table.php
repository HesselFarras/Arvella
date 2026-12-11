<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('match_requests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('requester_id');
            $table->uuid('target_id');
            $table->string('scope', 10);
            $table->uuid('event_id')->nullable();
            $table->string('status', 12)->default('pending');
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->string('room_token', 64)->nullable();
            $table->timestamps();
            $table->index(['target_id', 'status']);
            $table->index(['requester_id', 'status']);
            $table->index(['expires_at', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('match_requests');
    }
};
