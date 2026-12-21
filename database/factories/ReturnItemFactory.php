<?php

namespace Database\Factories;

use App\Models\OrderItem;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnItem>
 */
class ReturnItemFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'return_id' => ReturnRequest::factory(),
            'order_item_id' => fn (array $attributes): OrderItem => OrderItem::factory()->create([
                'order_id' => ReturnRequest::query()->find($attributes['return_id'])?->order_id,
            ]),
            'quantity' => 1,
            'refund_amount' => 125000,
        ];
    }
}
