<?php

namespace Database\Factories\Commerce;

use App\Models\Account\User;
use App\Models\Commerce\Plan;
use App\Models\Commerce\Subscription;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Subscription> */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'plan_id' => Plan::factory(),
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addMonth(),
            'is_demo' => true,
        ];
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => 'active', 'starts_at' => now(), 'ends_at' => now()->addMonth(), 'cancelled_at' => null]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['status' => 'expired', 'starts_at' => now()->subMonths(2), 'ends_at' => now()->subMonth()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => ['status' => 'cancelled', 'starts_at' => now()->subWeek(), 'cancelled_at' => now()]);
    }

    public function demo(): static
    {
        return $this->state(fn () => ['is_demo' => true]);
    }
}
