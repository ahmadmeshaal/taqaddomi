<?php

namespace Database\Factories\Messaging;

use App\Models\Messaging\Conversation;
use App\Models\Messaging\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Message> */
class MessageFactory extends Factory
{
    protected $model = Message::class;

    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'sender_id' => fn (array $a) => Conversation::findOrFail($a['conversation_id'])->created_by,
            'type' => 'text',
            'content' => 'How did your project go today?',
            'client_message_id' => fake()->uuid(),
        ];
    }
}
