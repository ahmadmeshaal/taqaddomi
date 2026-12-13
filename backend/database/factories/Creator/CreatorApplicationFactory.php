<?php

namespace Database\Factories\Creator;

use App\Models\Account\User;
use App\Models\Creator\CreatorApplication;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreatorApplication> */
class CreatorApplicationFactory extends Factory
{
    protected $model = CreatorApplication::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'expertise' => 'Programming education',
            'experience' => 'Documented a fictional learning project.',
            'status' => 'pending',
        ];
    }
}
