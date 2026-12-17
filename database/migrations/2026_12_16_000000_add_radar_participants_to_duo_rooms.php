<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->foreignUuid('host_session_id')->nullable()->constrained('guest_sessions')->nullOnDelete();
            $table->foreignUuid('guest_session_id')->nullable()->constrained('guest_sessions')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('host_session_id');
            $table->dropConstrainedForeignId('guest_session_id');
        });
    }
};
