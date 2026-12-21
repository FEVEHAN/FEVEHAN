<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderItem>
 */
class OrderItemFactory extends Factory
{
    /** A line copied from a variant at order time. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'product_variant_id' => ProductVariant::factory(),
            'product_id' => fn (array $attributes): ?int => $this->variant($attributes)?->product_id,
            'name' => fn (array $attributes): array => $this->variant($attributes)?->product?->getTranslations('name') ?? ['tr' => 'Amber ve Sedir'],
            'variant_name' => fn (array $attributes): array => $this->variant($attributes)?->getTranslations('name') ?? ['tr' => '220 g'],
            'sku' => fn (array $attributes): ?string => $this->variant($attributes)?->sku,
            'unit_price' => fn (array $attributes): int => $this->variant($attributes)?->price ?? 125000,
            'compare_at_price' => null,
            'quantity' => 1,
            'line_total' => fn (array $attributes): int => $attributes['unit_price'] * $attributes['quantity'],
            'options' => null,
            'returned_quantity' => 0,
        ];
    }

    /** @param  array<string, mixed>  $attributes */
    private function variant(array $attributes): ?ProductVariant
    {
        return ProductVariant::query()->with('product')->find($attributes['product_variant_id']);
    }
}
