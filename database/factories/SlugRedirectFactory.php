<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\SlugRedirect;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SlugRedirect>
 */
class SlugRedirectFactory extends Factory
{
    /** An old address of a product (301 to its current one). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'locale' => 'tr',
            'slug' => 'eski-urun-'.fake()->unique()->lexify('??????'),
            'sluggable_type' => (new Product)->getMorphClass(),
            'sluggable_id' => Product::factory(),
        ];
    }
}
