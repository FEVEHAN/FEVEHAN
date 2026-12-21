<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'order_id' => Order::factory(),
            'provider' => 'iyzico',
            'method' => PaymentMethod::Card,
            'status' => PaymentStatus::Paid,
            'amount' => 132990,
            'refunded_amount' => 0,
            'reference' => 'IYZ-'.fake()->unique()->numerify('########'),
            'installments' => 1,
            'card_brand' => 'Visa',
            'card_last4' => '4242',
            'paid_at' => now(),
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Failed,
            'paid_at' => null,
        ]);
    }

    public function refunded(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Refunded,
            'refunded_amount' => $attributes['amount'],
        ]);
    }
}
