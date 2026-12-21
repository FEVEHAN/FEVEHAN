<?php

namespace Database\Factories;

use App\Models\Passkey;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Passkey>
 */
class PasskeyFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => 'iCloud Anahtar Zinciri',
            'credential_id' => Str::random(43),
            'public_key' => '',
            'sign_count' => 0,
            'device' => 'Safari · MacBook',
        ];
    }
}
