<?php

namespace Database\Factories\Social;

use App\Models\Account\User;
use App\Models\Social\Comment;
use App\Models\Social\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Comment> */
class CommentFactory extends Factory
{
    protected $model = Comment::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'post_id' => Post::factory()->published(),
            'content' => 'What helped you find this approach?',
        ];
    }
}
