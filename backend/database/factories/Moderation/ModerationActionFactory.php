<?php

namespace Database\Factories\Moderation;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Moderation\ModerationAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ModerationAction> */
class ModerationActionFactory extends Factory
{
    protected $model = ModerationAction::class;

    public function definition(): array
    {
        return [
            'admin_id' => Admin::factory(),
            'target_type' => 'user',
            'target_id' => User::factory(),
            'action_type' => 'warning',
            'reason' => 'Documented practice decision.',
            'starts_at' => now(),
        ];
    }
}
