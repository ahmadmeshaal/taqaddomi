<?php

namespace Database\Factories\Creator;

use App\Models\Creator\Book;
use App\Models\Creator\CreatorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Book> */
class BookFactory extends Factory
{
    protected $model = Book::class;

    public function definition(): array
    {
        return [
            'creator_profile_id' => CreatorProfile::factory(),
            'title' => 'My learning notebook',
            'status' => 'draft',
            'language' => 'en',
        ];
    }
}
