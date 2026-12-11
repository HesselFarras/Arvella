<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->string('guest_key_hash', 64)->nullable()->after('guest_name');
            $table->string('status', 20)->default('open')->after('guest_key_hash');
        });
    }

    public function down(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->dropColumn(['guest_session_id', 'status']);
        });
    }
};
