<?php

namespace Database\Factories\Creator;

use App\Models\Creator\Book;
use App\Models\Creator\BookChapter;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BookChapter> */
class BookChapterFactory extends Factory
{
    protected $model = BookChapter::class;

    public function definition(): array
    {
        return [
            'book_id' => Book::factory(),
            'title' => 'Practice notes',
            'content' => 'A fictional worked example from the practice journal.',
            'sort_order' => 0,
        ];
    }
}
