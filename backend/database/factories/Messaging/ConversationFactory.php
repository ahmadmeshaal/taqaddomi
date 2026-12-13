<?php

namespace Database\Factories\Messaging;

use App\Models\Account\User;
use App\Models\Messaging\Conversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Conversation> */
class ConversationFactory extends Factory
{
    protected $model = Conversation::class;

    public function configure(): static
    {
        return $this->afterCreating(function (Conversation $conversation) {
            $conversation->participants()->attach([$conversation->created_by, $conversation->requested_to], [
                'joined_at' => $conversation->created_at,
            ]);
        });
    }

    public function definition(): array
    {
        return [
            'created_by' => User::factory(),
            'requested_to' => User::factory(),
            'direct_pair_key' => function (array $attributes) {
                $ids = [$attributes['created_by'], $attributes['requested_to']];
                sort($ids, SORT_NUMERIC);

                return implode(':', $ids);
            },
            'status' => 'pending',
        ];
    }
}
