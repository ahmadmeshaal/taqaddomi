<?php

namespace Database\Factories\Commerce;

use App\Models\Commerce\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    protected $model = Plan::class;

    public function definition(): array
    {
        return [
            'name' => 'Demo plan',
            'slug' => 'demo-'.fake()->unique()->numerify('########'),
            'price' => '4.990',
            'currency' => 'JOD',
            'billing_period' => 'monthly',
            'feature_limits' => ['advanced_analytics' => true],
        ];
    }
}
