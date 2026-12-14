<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->string('room_code', 12)->nullable()->unique()->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->dropUnique(['room_code']);
            $table->dropColumn('room_code');
        });
    }
};
