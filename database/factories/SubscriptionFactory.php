<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    /** A refill every two months at 10 % off. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'product_variant_id' => ProductVariant::factory()->for(Product::factory()->refill())->state([
                'name' => ['tr' => '250 ml', 'en' => '250 ml'],
                'size_code' => '250ml',
                'price' => 79000,
            ]),
            'quantity' => 1,
            'interval_months' => 2,
            'next_delivery_at' => now()->addWeeks(3)->toDateString(),
            'status' => SubscriptionStatus::Active,
            'discount' => (int) config('shop.subscription.discount', 10),
            'started_at' => now()->subMonth()->toDateString(),
        ];
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Paused,
            'paused_until' => now()->addMonth()->toDateString(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Kokuyu değiştirmek istiyorum.',
        ]);
    }
}
