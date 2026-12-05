<?php

namespace Database\Factories\Moderation;

use App\Models\Account\User;
use App\Models\Moderation\Report;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Report> */
class ReportFactory extends Factory
{
    protected $model = Report::class;

    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'reportable_type' => 'user',
            'reportable_id' => User::factory(),
            'reason' => 'other',
            'description' => 'Please review this fictional example.',
        ];
    }
}
