<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->uuid('frame_id')->nullable()->after('event_id');
            $table->foreign('frame_id')->references('id')->on('event_frames')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->dropForeign(['frame_id']);
            $table->dropColumn('frame_id');
        });
    }
};
