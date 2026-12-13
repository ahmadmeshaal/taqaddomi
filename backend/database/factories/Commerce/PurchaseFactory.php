<?php

namespace Database\Factories\Commerce;

use App\Models\Account\User;
use App\Models\Commerce\Product;
use App\Models\Commerce\ProductVersion;
use App\Models\Commerce\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Purchase> */
class PurchaseFactory extends Factory
{
    protected $model = Purchase::class;

    public function definition(): array
    {
        return [
            'buyer_id' => User::factory(),
            'product_version_id' => ProductVersion::factory()->approved()->for(Product::factory()->state(['status' => 'published'])),
            'price_at_purchase' => fn (array $a) => ProductVersion::findOrFail($a['product_version_id'])->price,
            'currency' => fn (array $a) => ProductVersion::findOrFail($a['product_version_id'])->currency,
            'purchased_at' => now(),
            'is_demo' => true,
        ];
    }
}
