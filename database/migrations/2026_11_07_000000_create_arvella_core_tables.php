<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('subscription_status')->default('trial');
            $table->timestamps();
        });

        Schema::create('events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('org_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('name');
            $table->string('event_code')->unique();
            $table->string('frame_url')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->unsignedInteger('print_limit_per_guest')->default(1);
            $table->unsignedInteger('retention_days')->default(7);
            $table->string('status')->default('draft');
            $table->timestamps();
        });

        Schema::create('booths', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('name');
            $table->string('qr_code')->unique();
            $table->timestamps();
        });

        Schema::create('guest_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('booth_id')->nullable()->constrained('booths')->nullOnDelete();
            $table->string('photo_url')->nullable();
            $table->boolean('consent_public_display')->default(false);
            $table->boolean('consent_retention')->default(false);
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index('event_id');
        });

        Schema::create('interest_tags', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->string('tag_name');
            $table->unique(['event_id', 'tag_name']);
        });

        Schema::create('guest_interests', function (Blueprint $table) {
            $table->foreignUuid('guest_id')->constrained('guest_sessions')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('interest_tags')->cascadeOnDelete();
            $table->primary(['guest_id', 'tag_id']);
            $table->index('tag_id');
        });

        Schema::create('match_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('guest_a')->constrained('guest_sessions')->cascadeOnDelete();
            $table->foreignUuid('guest_b')->constrained('guest_sessions')->cascadeOnDelete();
            $table->unsignedInteger('shared_tag_count')->default(1);
            $table->timestamp('matched_at')->useCurrent();
            $table->unique(['event_id', 'guest_a', 'guest_b']);
        });

        Schema::create('print_jobs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('event_id')->constrained('events')->cascadeOnDelete();
            $table->foreignUuid('guest_id')->constrained('guest_sessions')->cascadeOnDelete();
            $table->string('status')->default('queued');
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('printed_at')->nullable();
            $table->timestamps();
            $table->index(['event_id', 'status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_jobs');
        Schema::dropIfExists('match_logs');
        Schema::dropIfExists('guest_interests');
        Schema::dropIfExists('interest_tags');
        Schema::dropIfExists('guest_sessions');
        Schema::dropIfExists('booths');
        Schema::dropIfExists('events');
        Schema::dropIfExists('organizations');
    }
};
