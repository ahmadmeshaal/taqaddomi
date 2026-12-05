<?php

namespace Database\Factories\AI;

use App\Models\Account\User;
use App\Models\AI\AiInsight;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiInsight> */
class AiInsightFactory extends Factory
{
    protected $model = AiInsight::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'progress_analysis',
            'status' => 'pending',
        ];
    }
}
