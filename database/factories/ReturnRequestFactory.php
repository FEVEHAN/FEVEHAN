<?php

namespace Database\Factories;

use App\Enums\ReturnResolution;
use App\Enums\ReturnStatus;
use App\Models\Order;
use App\Models\ReturnRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReturnRequest>
 */
class ReturnRequestFactory extends Factory
{
    /** A refund request on a delivered order. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory()->delivered(),
            'user_id' => fn (array $attributes): ?int => Order::query()->find($attributes['order_id'])?->user_id,
            'status' => ReturnStatus::Requested,
            'resolution' => ReturnResolution::Refund,
            'reason' => 'disliked_scent',
            'refund_amount' => 125000,
            'refund_to' => 'original',
            'return_method' => 'drop_off',
            'return_code' => 'YK-'.fake()->numerify('## ### ###'),
            'return_code_expires_at' => now()->addDays((int) config('shop.return_code_days', 7))->toDateString(),
        ];
    }

    public function inspecting(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReturnStatus::Inspecting,
            'carrier' => 'yurtici',
            'tracking_number' => fake()->numerify('############'),
            'received_at' => now()->subDay(),
            'inspect_by' => now()->addDays(2),
        ]);
    }

    public function refunded(): static
    {
        return $this->inspecting()->state(fn (array $attributes) => [
            'status' => ReturnStatus::Refunded,
            'refunded_at' => now(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReturnStatus::Rejected,
            'reject_reason' => 'Ürün kullanılmış olarak ulaştı.',
        ]);
    }
}
