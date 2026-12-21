<?php

namespace Database\Factories;

use App\Enums\PointEntryStatus;
use App\Enums\PointEntryType;
use App\Models\PointEntry;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointEntry>
 */
class PointEntryFactory extends Factory
{
    /** Order points, usable for twelve months. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => PointEntryType::EarnOrder,
            'status' => PointEntryStatus::Available,
            'points' => 150,
            'remaining' => 150,
            'expires_at' => now()->addMonths((int) config('loyalty.expiry_months', 12)),
            'available_at' => now(),
            'meta' => null,
        ];
    }

    /** Waiting for the order's return window to close. */
    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PointEntryStatus::Pending,
            'remaining' => 0,
            'expires_at' => null,
            'available_at' => now()->addDays((int) config('loyalty.return_window_days', 14)),
        ]);
    }

    public function expiringIn(int $days): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->addDays($days),
        ]);
    }

    public function birthday(int $points = 100): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PointEntryType::Birthday,
            'points' => $points,
            'remaining' => $points,
            'meta' => ['period' => now()->format('Y')],
        ]);
    }

    public function welcome(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PointEntryType::Welcome,
            'points' => (int) config('loyalty.welcome', 100),
            'remaining' => (int) config('loyalty.welcome', 100),
        ]);
    }

    /** Points spent on an order (a negative row). */
    public function spend(int $points = 100): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => PointEntryType::Spend,
            'status' => PointEntryStatus::Spent,
            'points' => -$points,
            'remaining' => 0,
            'expires_at' => null,
        ]);
    }
}
