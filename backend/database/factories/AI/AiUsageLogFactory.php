<?php

namespace Database\Factories\AI;

use App\Models\Account\User;
use App\Models\AI\AiUsageLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AiUsageLog> */
class AiUsageLogFactory extends Factory
{
    protected $model = AiUsageLog::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'feature_type' => 'progress_analysis',
            'provider' => 'synthetic',
            'request_id' => fake()->uuid(),
            'status' => 'pending',
        ];
    }
}
