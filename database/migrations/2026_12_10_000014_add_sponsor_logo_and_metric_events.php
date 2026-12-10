<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->string('sponsor_logo_path')->nullable();
        });

        Schema::create('metric_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('dedup_key', 120)->unique();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metric_events');
        Schema::table('events', function (Blueprint $table) {
            $table->dropColumn('sponsor_logo_path');
        });
    }
};
