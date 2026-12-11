<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('SEED_DEFAULT_PASSWORD');
        if (! $password && app()->environment('production')) {
            $this->command?->warn('Lewati akun demo: set SEED_DEFAULT_PASSWORD untuk production.');

            return;
        }
        $password ??= 'password';

        User::updateOrCreate(['email' => 'organizer@example.com'], [
            'name' => 'Arvella Organizer',
            'password' => $password,
            'role' => 'organizer',
        ]);
        User::updateOrCreate(['email' => 'operator@example.com'], [
            'name' => 'Arvella Print Operator',
            'password' => $password,
            'role' => 'operator',
        ]);
        User::updateOrCreate(['email' => 'admin@example.com'], [
            'name' => 'Arvella Admin',
            'password' => $password,
            'role' => 'admin',
        ]);
    }
}
