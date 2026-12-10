<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->boolean('enable_single')->default(true);
            $table->boolean('enable_invite')->default(true);
            $table->boolean('enable_radar')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn(['enable_single', 'enable_invite', 'enable_radar']);
        });
    }
};
