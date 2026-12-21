<?php

namespace Database\Factories;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * A paid card order being prepared: one 220 g candle (1.250 TL) and
     * shipping (below the free shipping line).
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = fake()->firstName();
        $lastName = fake()->lastName();
        $shipping = (int) config('shop.shipping_fee', 7990);
        $address = [
            'title' => 'Ev',
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => '+905'.fake()->numerify('#########'),
            'phone_country' => 'TR',
            'city' => 'İstanbul',
            'district' => 'Kadıköy',
            'place' => 'Caferağa',
            'line' => 'Moda Cad. No.: '.fake()->numberBetween(1, 120),
            'postal_code' => '34710',
            'lines' => ['Caferağa Mah. Moda Cad. No.: 12', 'Kadıköy / İstanbul'],
            'billing_type' => 'individual',
        ];

        return [
            'user_id' => User::factory(),
            'status' => OrderStatus::Processing,
            'payment_method' => PaymentMethod::Card,
            'payment_status' => PaymentStatus::Paid,
            'subtotal' => 125000,
            'discount_total' => 0,
            'shipping_total' => $shipping,
            'grand_total' => 125000 + $shipping,
            'tax_total' => (125000 + $shipping) - intdiv((125000 + $shipping) * 100, 120),
            'email' => fn (array $attributes): string => User::query()->find($attributes['user_id'])?->email ?? fake()->safeEmail(),
            'phone' => $address['phone'],
            'locale' => 'tr',
            'shipping_address' => $address,
            'billing_address' => $address,
            'points_rate' => 1.0,
            'placed_at' => now()->subHours(2),
            'paid_at' => now()->subHours(2),
        ];
    }

    /** Placed without an account. */
    public function guest(): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => null,
            'email' => fake()->safeEmail(),
        ]);
    }

    public function pendingPayment(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::PendingPayment,
            'payment_method' => PaymentMethod::BankTransfer,
            'payment_status' => PaymentStatus::Pending,
            'paid_at' => null,
            'transfer_due_at' => now()->addDays((int) config('shop.transfer_days', 3))->endOfDay(),
        ]);
    }

    public function shipped(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Shipped,
            'carrier' => 'yurtici',
            'tracking_number' => fake()->numerify('############'),
            'placed_at' => now()->subDays(2),
            'paid_at' => now()->subDays(2),
            'shipped_at' => now()->subDay(),
            'estimated_delivery_from' => now()->addDay()->toDateString(),
            'estimated_delivery_to' => now()->addDays(2)->toDateString(),
        ]);
    }

    /** Delivered a number of days ago (14 days of returns from then). */
    public function delivered(int $daysAgo = 3): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Delivered,
            'carrier' => 'yurtici',
            'tracking_number' => fake()->numerify('############'),
            'placed_at' => now()->subDays($daysAgo + 2),
            'paid_at' => now()->subDays($daysAgo + 2),
            'shipped_at' => now()->subDays($daysAgo + 1),
            'delivered_at' => now()->subDays($daysAgo),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OrderStatus::Cancelled,
            'payment_status' => PaymentStatus::Refunded,
            'cancelled_at' => now(),
            'cancel_reason' => 'Vazgeçtim',
        ]);
    }

    public function returned(): static
    {
        return $this->delivered(10)->state(fn (array $attributes) => [
            'status' => OrderStatus::Returned,
            'payment_status' => PaymentStatus::Refunded,
        ]);
    }

    public function cashOnDelivery(): static
    {
        return $this->state(fn (array $attributes) => [
            'payment_method' => PaymentMethod::CashOnDelivery,
            'payment_status' => PaymentStatus::Pending,
            'cod_fee' => (int) config('shop.cod_fee', 2990),
            'grand_total' => $attributes['grand_total'] + (int) config('shop.cod_fee', 2990),
            'paid_at' => null,
        ]);
    }
}
