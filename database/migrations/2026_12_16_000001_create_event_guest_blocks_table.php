<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('event_guest_blocks', function (Blueprint $table): void {
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('guest_a')->constrained('guest_sessions')->cascadeOnDelete();
            $table->foreignUuid('guest_b')->constrained('guest_sessions')->cascadeOnDelete();
            $table->foreignUuid('blocked_by')->constrained('guest_sessions')->cascadeOnDelete();
            $table->foreignUuid('room_id')->nullable()->constrained('duo_rooms')->nullOnDelete();
            $table->timestamps();
            $table->primary(['event_id', 'guest_a', 'guest_b']);
            $table->index(['event_id', 'blocked_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_guest_blocks');
    }
};
