<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\StockAlert;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAlert>
 */
class StockAlertFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'user_id' => null,
            'product_id' => Product::factory(),
            'product_variant_id' => null,
            'locale' => 'tr',
        ];
    }

    public function notified(): static
    {
        return $this->state(fn (array $attributes) => [
            'notified_at' => now(),
        ]);
    }
}
