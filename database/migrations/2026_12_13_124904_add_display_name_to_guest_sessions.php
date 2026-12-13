<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->string('display_name', 40)->nullable()->after('event_id');
        });
    }

    public function down(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->dropColumn('display_name');
        });
    }
};
