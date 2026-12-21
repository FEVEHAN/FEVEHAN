<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductImage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductImage>
 */
class ProductImageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'path' => 'assets/media/gul-oda-kokusu-1.png',
            'alt' => ['tr' => 'Kavanozda kokulu mum', 'en' => 'Scented candle in a jar'],
            'width' => 128,
            'height' => 160,
            'sort' => 0,
        ];
    }
}
