<?php

namespace Database\Factories\Tracking;

use App\Models\Tracking\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<Category> */
class CategoryFactory extends Factory
{
    protected $model = Category::class;

    public function definition(): array
    {
        return [
            'name_en' => fake()->unique()->words(2, true),
            'name_ar' => 'تصنيف تجريبي',
            'slug' => fn (array $a) => Str::slug($a['name_en']),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['is_active' => false]);
    }
}
