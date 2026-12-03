<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->foreignId('owner_id')->nullable()->after('org_id')->constrained('users')->nullOnDelete();
            $table->index(['owner_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dropForeign(['owner_id']);
            $table->dropIndex(['owner_id', 'status']);
            $table->dropColumn('owner_id');
        });
    }
};
