<?php

namespace Database\Factories\Tracking;

use App\Models\Tracking\Entry;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Entry> */
class EntryFactory extends Factory
{
    protected $model = Entry::class;

    public function definition(): array
    {
        return [
            'tracker_id' => Tracker::factory(),
            'activity_date' => today(),
            'original_local_date' => today(),
            'activity_timezone' => 'UTC',
            'content' => 'Tested a new approach and recorded the result.',
            'visibility' => 'private',
            'streak_eligible' => true,
        ];
    }
}
