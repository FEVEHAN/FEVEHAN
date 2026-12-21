<?php

namespace Database\Factories;

use App\Models\PriceHistory;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceHistory>
 */
class PriceHistoryFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_variant_id' => ProductVariant::factory(),
            'channel' => PriceHistory::CHANNEL_WEB,
            'price' => fake()->numberBetween(30000, 300000),
            'recorded_at' => now(),
        ];
    }
}
