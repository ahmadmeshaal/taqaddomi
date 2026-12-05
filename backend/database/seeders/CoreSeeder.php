<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class CoreSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            Core\CategorySeeder::class,
            Core\TagSeeder::class,
            Core\PlanSeeder::class,
            Core\SystemSettingSeeder::class,
            Core\ReservedUsernameSeeder::class,
        ]);
    }
}
