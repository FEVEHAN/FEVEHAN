<?php

namespace Database\Factories;

use App\Enums\CouponSource;
use App\Enums\CouponType;
use App\Models\Coupon;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Coupon>
 */
class CouponFactory extends Factory
{
    /** A public 10 % code for a month. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('KOD####??')),
            'type' => CouponType::Percent,
            'value' => 10,
            'min_basket' => 0,
            'starts_at' => now()->subDay(),
            'expires_at' => now()->addMonth(),
            'used_count' => 0,
            'single_use' => false,
            'is_combinable' => false,
            'source' => CouponSource::Campaign,
            'description' => null,
            'is_active' => true,
        ];
    }

    /** A line under the code in the cart and the account ("Mum ve difüzörlerde geçerli."). */
    public function described(string $turkish, ?string $english = null): static
    {
        return $this->state(fn (array $attributes) => [
            'description' => array_filter(['tr' => $turkish, 'en' => $english]),
        ]);
    }

    public function percent(int $percent): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CouponType::Percent,
            'value' => $percent,
        ]);
    }

    /** A fixed discount in kuruş. */
    public function amount(int $amount): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CouponType::Amount,
            'value' => $amount,
        ]);
    }

    public function freeShipping(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => CouponType::FreeShipping,
            'value' => 0,
        ]);
    }

    public function minimum(int $basket): static
    {
        return $this->state(fn (array $attributes) => [
            'min_basket' => $basket,
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'starts_at' => now()->subMonths(2),
            'expires_at' => now()->subDay(),
        ]);
    }

    /** One customer's own code (birthday, review reward, tier gift). */
    public function forUser(?User $user = null, CouponSource $source = CouponSource::Manual): static
    {
        return $this->state(fn (array $attributes) => [
            'user_id' => $user?->getKey() ?? User::factory(),
            'source' => $source,
            'single_use' => true,
            'per_user_limit' => 1,
        ]);
    }
}
