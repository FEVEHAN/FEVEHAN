<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Wishlist>
 */
class WishlistFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'share_token' => null,
            'share_opened' => 0,
        ];
    }

    public function shared(): static
    {
        return $this->state(fn (array $attributes) => [
            'share_token' => Str::lower(Str::random(6)),
            'shared_at' => now(),
        ]);
    }
}
