<?php

namespace Database\Factories\Moderation;

use App\Models\Moderation\AccountAppeal;
use App\Models\Moderation\ModerationAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AccountAppeal> */
class AccountAppealFactory extends Factory
{
    protected $model = AccountAppeal::class;

    public function definition(): array
    {
        return [
            'moderation_action_id' => ModerationAction::factory(),
            'user_id' => fn (array $a) => ModerationAction::findOrFail($a['moderation_action_id'])->target_id,
            'reason' => 'Please reconsider this practice decision.',
        ];
    }
}
