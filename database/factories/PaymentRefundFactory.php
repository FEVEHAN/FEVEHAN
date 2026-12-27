<?php

namespace Database\Factories;

use App\Enums\PaymentRefundStatus;
use App\Models\Payment;
use App\Models\PaymentRefund;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PaymentRefund>
 */
class PaymentRefundFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'payment_id' => Payment::factory(),
            'amount' => 50000,
            'status' => PaymentRefundStatus::Pending,
        ];
    }

    public function done(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentRefundStatus::Done,
            'attempts' => 1,
            'completed_at' => now(),
        ]);
    }

    public function failed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentRefundStatus::Failed,
            'attempts' => 1,
            'error' => 'The provider refused the refund.',
        ]);
    }
}
