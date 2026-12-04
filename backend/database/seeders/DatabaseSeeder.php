<?php

namespace Database\Seeders;

use App\Models\Account\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            return;
        }

        User::factory()->create([
            'full_name' => 'Test User',
        ]);
    }
}
