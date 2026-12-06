<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->string('host_key_hash', 64)->nullable()->after('token');
        });
    }

    public function down(): void
    {
        Schema::table('duo_rooms', function (Blueprint $table): void {
            $table->dropColumn('host_key_hash');
        });
    }
};
