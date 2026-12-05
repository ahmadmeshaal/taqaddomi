<?php

namespace Database\Factories\Tracking;

use App\Models\Tracking\Tracker;
use App\Models\Tracking\TrackerStatusEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrackerStatusEvent> */
class TrackerStatusEventFactory extends Factory
{
    protected $model = TrackerStatusEvent::class;

    public function definition(): array
    {
        return [
            'tracker_id' => Tracker::factory(),
            'old_status' => null,
            'new_status' => 'active',
            'occurred_at' => now(),
            'effective_date' => today(),
        ];
    }
}
