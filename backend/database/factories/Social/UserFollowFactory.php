<?php

namespace Database\Factories\Social;

use App\Models\Account\User;
use App\Models\Social\UserFollow;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<UserFollow> */
class UserFollowFactory extends Factory
{
    protected $model = UserFollow::class;

    public function definition(): array
    {
        return [
            'follower_id' => User::factory(),
            'following_id' => User::factory(),
            'status' => 'pending',
        ];
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['status' => 'accepted', 'accepted_at' => now()]);
    }
}
