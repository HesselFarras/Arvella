<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('duo_reports', function (Blueprint $table): void {
            $table->id();
            $table->string('room_token', 64)->index();
            $table->string('reason', 500);
            $table->string('reporter_name', 40)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('duo_reports');
    }
};
