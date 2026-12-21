<?php

namespace Database\Factories;

use App\Models\EventTicket;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EventTicket>
 */
class EventTicketFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_item_id' => OrderItem::factory(),
            'product_id' => Product::factory(),
            'issued_at' => now(),
        ];
    }

    /** Waiting for the payment. */
    public function closed(): static
    {
        return $this->state(['issued_at' => null]);
    }

    public function checkedIn(): static
    {
        return $this->state(['checked_in_at' => now()]);
    }
}
