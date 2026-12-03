<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->unsignedTinyInteger('photo_attempts')->default(0)->after('photo_url');
            $table->timestamp('photo_uploaded_at')->nullable()->after('photo_attempts');
            $table->string('photo_sha256', 64)->nullable()->after('photo_uploaded_at')->index();
        });
    }

    public function down(): void
    {
        Schema::table('guest_sessions', function (Blueprint $table): void {
            $table->dropIndex(['photo_sha256']);
            $table->dropColumn(['photo_attempts', 'photo_uploaded_at', 'photo_sha256']);
        });
    }
};
