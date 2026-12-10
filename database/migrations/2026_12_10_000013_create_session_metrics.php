<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('session_metrics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->nullable()->constrained('events')->cascadeOnDelete();
            $table->string('scope', 10)->default('event');
            $table->string('mode', 20);
            $table->string('metric_type', 20);
            $table->unsignedInteger('metric_count')->default(0);
            $table->date('recorded_date');
            $table->timestamps();
            $table->unique(['event_id', 'scope', 'mode', 'metric_type', 'recorded_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('session_metrics');
    }
};
