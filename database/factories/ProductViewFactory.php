<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductView;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProductView>
 */
class ProductViewFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'session_id' => Str::random(40),
            'product_id' => Product::factory(),
            'viewed_at' => now(),
        ];
    }
}
