<?php

namespace Database\Factories;

use App\Models\GiftReceipt;
use App\Models\Order;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftReceipt>
 */
class GiftReceiptFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'recipient_name' => fake()->firstName(),
            'sender_name' => fake()->firstName(),
            'message' => 'Yeni evin hayırlı olsun! Salonda yakarsın diye düşündüm.',
            'items' => [],
            'expires_at' => now()->addDays(30)->toDateString(),
        ];
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now(),
        ]);
    }
}
