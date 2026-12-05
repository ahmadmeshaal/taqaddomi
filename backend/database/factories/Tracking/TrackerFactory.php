<?php

namespace Database\Factories\Tracking;

use App\Models\Account\User;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Tracker> */
class TrackerFactory extends Factory
{
    protected $model = Tracker::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->randomElement(['Learning Laravel', 'Reading notebook', 'رحلتي في البرمجة']),
            'type' => 'journey',
            'status' => 'active',
            'start_date' => today()->toDateString(),
            'timezone' => 'UTC',
            'visibility' => 'private',
        ];
    }

    public function journey(): static
    {
        return $this->state(fn () => ['type' => 'journey']);
    }

    public function habit(): static
    {
        return $this->state(fn () => ['type' => 'habit']);
    }

    public function active(): static
    {
        return $this->state(fn () => ['status' => 'active', 'completed_at' => null, 'completed_on' => null, 'archived_at' => null]);
    }

    public function completed(): static
    {
        return $this->state(fn () => ['status' => 'completed', 'completed_at' => now(), 'completed_on' => today()]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }

    public function privateTracker(): static
    {
        return $this->state(fn () => ['visibility' => 'private']);
    }

    public function sharedTracker(): static
    {
        return $this->state(fn () => ['visibility' => 'shared']);
    }
}
