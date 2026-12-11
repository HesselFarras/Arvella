<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('duo_reports', function (Blueprint $table): void {
            $table->string('reason_code', 30)->nullable()->after('reason');
        });
    }

    public function down(): void
    {
        Schema::table('duo_reports', function (Blueprint $table): void {
            $table->dropColumn('reason_code');
        });
    }
};
