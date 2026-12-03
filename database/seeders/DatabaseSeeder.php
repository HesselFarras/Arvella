<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(['email' => 'organizer@example.com'], [
            'name' => 'Arvella Organizer',
            'password' => 'password',
            'role' => 'organizer',
        ]);
        User::updateOrCreate(['email' => 'operator@example.com'], [
            'name' => 'Arvella Print Operator',
            'password' => 'password',
            'role' => 'operator',
        ]);
    }
}
