<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'sku' => 'MUM-'.strtoupper(fake()->unique()->bothify('???-####')),
            'name' => ['tr' => '220 g', 'en' => '220 g'],
            'size_code' => 'medium',
            'price' => 125000,
            'compare_at_price' => null,
            'stock' => 25,
            'weight_grams' => 550,
            'burn_time' => ['tr' => '45 saat', 'en' => '45 hours'],
            'is_default' => false,
            'sort' => 0,
        ];
    }

    public function asDefault(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
        ]);
    }

    /** Small, medium or large candle (90 g 590 TL, 220 g 1.250 TL, 450 g 2.190 TL). */
    public function size(string $code): static
    {
        [$grams, $price, $burn] = match ($code) {
            'small' => [90, 59000, 20],
            'large' => [450, 219000, 90],
            default => [220, 125000, 45],
        };

        return $this->state(fn (array $attributes) => [
            'name' => ['tr' => $grams.' g', 'en' => $grams.' g'],
            'size_code' => $code,
            'price' => $price,
            'weight_grams' => $grams + 330,
            'burn_time' => ['tr' => $burn.' saat', 'en' => $burn.' hours'],
        ]);
    }

    public function soldOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock' => 0,
        ]);
    }

    public function lowStock(int $stock = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'stock' => $stock,
        ]);
    }

    /** No stock count (digital gift card): never sells out. */
    public function unlimited(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock' => null,
        ]);
    }

    public function onSale(int $price, int $compareAtPrice): static
    {
        return $this->state(fn (array $attributes) => [
            'price' => $price,
            'compare_at_price' => $compareAtPrice,
        ]);
    }
}
