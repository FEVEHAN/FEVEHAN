<?php

namespace Database\Factories;

use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PaymentMethod>
 */
class PaymentMethodFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        [$brand, $issuer] = fake()->randomElement([
            ['Visa', 'Garanti BBVA · Bonus'],
            ['Mastercard', 'İş Bankası · Maximum'],
            ['Troy', 'Ziraat Bankası · Bankkart'],
        ]);

        return [
            'user_id' => User::factory(),
            'provider' => 'iyzico',
            'token' => Str::random(32),
            'brand' => $brand,
            'last4' => fake()->numerify('####'),
            'exp_month' => fake()->numberBetween(1, 12),
            'exp_year' => (int) now()->addYears(fake()->numberBetween(2, 5))->format('Y'),
            'holder' => mb_strtoupper(fake()->firstName().' '.fake()->lastName(), 'UTF-8'),
            'issuer' => $issuer,
            'is_default' => false,
        ];
    }

    public function asDefault(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
        ]);
    }

    public function expiringSoon(): static
    {
        return $this->state(fn (array $attributes) => [
            'exp_month' => (int) now()->addMonth()->format('n'),
            'exp_year' => (int) now()->addMonth()->format('Y'),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'exp_month' => (int) now()->subMonths(2)->format('n'),
            'exp_year' => (int) now()->subMonths(2)->format('Y'),
        ]);
    }
}
