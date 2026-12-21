<?php

namespace Database\Factories;

use App\Enums\ShipmentStatus;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Shipment>
 */
class ShipmentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->shipped(),
            'carrier' => 'yurtici',
            'tracking_number' => fake()->numerify('############'),
            'status' => ShipmentStatus::Shipped,
            'events' => [],
            'shipped_at' => now()->subDay(),
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ShipmentStatus::Delivered,
            'delivered_to' => 'Alıcının kendisine teslim edildi',
            'delivered_at' => now(),
        ]);
    }
}
