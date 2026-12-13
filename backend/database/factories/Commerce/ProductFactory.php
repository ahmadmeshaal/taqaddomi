<?php

namespace Database\Factories\Commerce;

use App\Models\Commerce\Product;
use App\Models\Creator\CreatorProfile;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Product> */
class ProductFactory extends Factory
{
    protected $model = Product::class;

    public function definition(): array
    {
        return [
            'creator_profile_id' => CreatorProfile::factory(),
            'title' => 'Weekly practice guide',
            'description' => 'A fictional practice workbook.',
            'type' => 'guide',
            'status' => 'draft',
        ];
    }
}
