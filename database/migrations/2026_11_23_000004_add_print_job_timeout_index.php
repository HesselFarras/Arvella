<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('print_jobs', function (Blueprint $table): void {
            $table->timestamp('claimed_at')->nullable()->after('attempts');
            $table->string('error_message')->nullable()->after('printed_at');
            $table->index(['status', 'claimed_at']);
        });
    }

    public function down(): void
    {
        Schema::table('print_jobs', function (Blueprint $table): void {
            $table->dropIndex(['status', 'claimed_at']);
            $table->dropColumn(['claimed_at', 'error_message']);
        });
    }
};
