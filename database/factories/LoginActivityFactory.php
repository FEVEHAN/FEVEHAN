<?php

namespace Database\Factories;

use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoginActivity>
 */
class LoginActivityFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'session_id' => null,
            'method' => 'password',
            'succeeded' => true,
            'device' => 'Chrome, macOS',
            'ip_address' => fake()->ipv4(),
            'location' => 'İstanbul',
            'created_at' => now(),
        ];
    }
}
