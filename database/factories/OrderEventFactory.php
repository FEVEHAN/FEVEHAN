<?php

namespace Database\Factories;

use App\Models\Order;
use App\Models\OrderEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OrderEvent>
 */
class OrderEventFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'status' => 'received',
            'note' => null,
            'location' => null,
            'is_estimate' => false,
            'notify_customer' => false,
            'happened_at' => now(),
        ];
    }

    public function status(string $status, ?string $location = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
            'location' => $location,
        ]);
    }
}
