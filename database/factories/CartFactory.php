<?php

namespace Database\Factories;

use App\Models\Cart;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Cart>
 */
class CartFactory extends Factory
{
    /** A guest's cart. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'session_id' => Str::random(40),
            'locale' => 'tr',
            'points' => 0,
            'gift_wrap' => false,
            'gift_receipt' => false,
        ];
    }

    public function forCustomer(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user?->getKey() ?? User::factory(),
            'session_id' => null,
        ]);
    }
}
