<?php

namespace Database\Factories\Tracking;

use App\Models\Tracking\Reminder;
use App\Models\Tracking\Tracker;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Reminder> */
class ReminderFactory extends Factory
{
    protected $model = Reminder::class;

    public function definition(): array
    {
        return [
            'tracker_id' => Tracker::factory(),
            'user_id' => fn (array $a) => Tracker::findOrFail($a['tracker_id'])->user_id,
            'local_time' => '09:00:00',
            'timezone' => 'UTC',
            'schedule' => ['type' => 'daily'],
            'is_active' => false,
        ];
    }
}
