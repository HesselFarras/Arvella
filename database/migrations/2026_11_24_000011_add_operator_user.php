<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (app()->environment('production')) {
            return;
        }
        DB::table('users')->insertOrIgnore([
            'name' => 'Arvella Print Operator',
            'email' => 'operator@example.com',
            'role' => 'operator',
            'password' => bcrypt('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('users')->where('email', 'operator@example.com')->delete();
    }
};
