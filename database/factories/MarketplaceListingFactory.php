<?php

namespace Database\Factories;

use App\Models\MarketplaceListing;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarketplaceListing>
 */
class MarketplaceListingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'channel' => 'trendyol',
            'product_variant_id' => ProductVariant::factory(),
            'external_sku' => strtoupper(fake()->unique()->bothify('MP-########')),
            'is_active' => true,
        ];
    }

    public function on(string $channel): static
    {
        return $this->state(['channel' => $channel]);
    }
}
