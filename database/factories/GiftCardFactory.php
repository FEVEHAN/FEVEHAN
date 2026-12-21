<?php

namespace Database\Factories;

use App\Models\GiftCard;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GiftCard>
 */
class GiftCardFactory extends Factory
{
    /** A 500 TL card sent by e-mail; code and token are made on create. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'initial_amount' => 50000,
            'balance' => 50000,
            'expires_at' => now()->addYears((int) config('shop.gift_card.years', 2))->toDateString(),
            'recipient_name' => fake()->firstName().' '.fake()->lastName(),
            'recipient_email' => fake()->safeEmail(),
            'sender_name' => fake()->firstName(),
            'message' => 'Yeni evin hayırlı olsun! Kokusunu sen seç diye düşündüm.',
            'deliver_at' => now(),
            'delivered_at' => now(),
            'is_active' => true,
        ];
    }

    public function forUser(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user?->getKey() ?? User::factory(),
        ]);
    }

    public function partlySpent(int $balance = 25000): static
    {
        return $this->state(fn (array $attributes) => [
            'balance' => $balance,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subDay()->toDateString(),
        ]);
    }
}
