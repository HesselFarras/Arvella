<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->string('session_token_hash', 64)->nullable()->unique()->after('id');
        });
    }

    public function down(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->dropUnique(['session_token_hash']);
            $table->dropColumn('session_token_hash');
        });
    }
};
