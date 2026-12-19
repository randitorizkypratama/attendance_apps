<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::factory()->hr()->create([
            'name' => 'HR User',
            'email' => 'hr@example.com',
        ]);

        User::factory()->create([
            'name' => 'Employee One',
            'email' => 'employee1@example.com',
        ]);

        User::factory()->create([
            'name' => 'Employee Two',
            'email' => 'employee2@example.com',
        ]);
    }
}
