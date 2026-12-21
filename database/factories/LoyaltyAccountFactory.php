<?php

namespace Database\Factories;

use App\Enums\LoyaltyTier;
use App\Models\LoyaltyAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoyaltyAccount>
 */
class LoyaltyAccountFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'tier' => LoyaltyTier::Member,
            'spend_12m' => 0,
            'balance_available' => 0,
            'balance_pending' => 0,
        ];
    }

    public function silver(): static
    {
        return $this->state(fn (array $attributes) => [
            'tier' => LoyaltyTier::Silver,
            'spend_12m' => LoyaltyTier::Silver->threshold(),
            'tier_valid_until' => now()->addYear()->endOfYear()->toDateString(),
        ]);
    }

    public function gold(): static
    {
        return $this->state(fn (array $attributes) => [
            'tier' => LoyaltyTier::Gold,
            'spend_12m' => LoyaltyTier::Gold->threshold(),
            'tier_valid_until' => now()->addYear()->endOfYear()->toDateString(),
        ]);
    }
}
