<?php

namespace Database\Factories;

use App\Enums\ReferralStatus;
use App\Models\Referral;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Referral>
 */
class ReferralFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'referrer_id' => User::factory(),
            'referred_name' => fake()->firstName().' '.mb_substr(fake()->lastName(), 0, 1).'.',
            'referred_email' => fake()->safeEmail(),
            'status' => ReferralStatus::Opened,
            'points' => 0,
            'opened_at' => now()->subDays(5),
        ];
    }

    /** The friend's first order is delivered; points wait for its return window. */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReferralStatus::Pending,
            'points' => (int) config('loyalty.referral', 250),
            'ordered_at' => now()->subDays(4),
            'delivered_at' => now()->subDays(2),
        ]);
    }

    public function rewarded(): static
    {
        return $this->pending()->state(fn (array $attributes) => [
            'status' => ReferralStatus::Rewarded,
            'rewarded_at' => now(),
        ]);
    }
}
