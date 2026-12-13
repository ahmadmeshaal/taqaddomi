<?php

namespace Database\Factories\Commerce;

use App\Models\Admin\Admin;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Media\MediaAsset;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductVersion> */
class ProductVersionFactory extends Factory
{
    protected $model = ProductVersion::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'version_number' => 1,
            'file_media_id' => MediaAsset::factory(),
            'title_snapshot' => 'Practice guide',
            'description_snapshot' => 'Demo edition.',
            'price' => '2.500',
            'currency' => 'JOD',
            'status' => 'draft',
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'status' => 'approved', 'file_media_id' => MediaAsset::factory()->practiceDocument(),
            'reviewed_by' => Admin::factory(), 'reviewed_at' => now(), 'submitted_at' => now(),
        ]);
    }
}
