<?php

namespace Database\Factories\Tracking;

use App\Models\Tracking\HabitRuleVersion;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<HabitRuleVersion> */
class HabitRuleVersionFactory extends Factory
{
    protected $model = HabitRuleVersion::class;

    public function definition(): array
    {
        return [
            'tracker_id' => Tracker::factory()->habit(),
            'rule_type' => 'daily',
            'effective_from' => today()->toDateString(),
        ];
    }
}
