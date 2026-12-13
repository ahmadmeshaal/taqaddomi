<?php

namespace Database\Factories\Creator;

use App\Models\Account\User;
use App\Models\Admin\Admin;
use App\Models\Creator\CreatorApplication;
use App\Models\Creator\CreatorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<CreatorProfile> */
class CreatorProfileFactory extends Factory
{
    protected $model = CreatorProfile::class;

    public function configure(): static
    {
        return $this->afterCreating(function (CreatorProfile $profile) {
            if (! CreatorApplication::approved()->where('user_id', $profile->user_id)->exists()) {
                CreatorApplication::factory()->create(['user_id' => $profile->user_id, 'expertise' => $profile->expertise,
                    'status' => 'approved', 'reviewed_by' => Admin::factory(), 'reviewed_at' => $profile->approved_at,
                    'created_at' => $profile->approved_at]);
            }
        });
    }

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'expertise' => 'Learning design',
            'public_author_name' => 'Demo Author '.fake()->firstName(),
            'approved_at' => now(),
        ];
    }
}
