<?php

namespace Database\Factories;

use App\Models\LoginCode;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<LoginCode>
 */
class LoginCodeFactory extends Factory
{
    /** A login code valid for ten minutes (the plain code is 123456). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'code_hash' => Hash::make('123456'),
            'purpose' => 'login',
            'attempts' => 0,
            'ip_address' => fake()->ipv4(),
            'expires_at' => now()->addMinutes(10),
        ];
    }

    public function code(string $code): static
    {
        return $this->state(fn (array $attributes) => [
            'code_hash' => Hash::make($code),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subMinute(),
        ]);
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now(),
        ]);
    }
}
