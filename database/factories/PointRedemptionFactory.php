<?php

namespace Database\Factories;

use App\Models\PointEntry;
use App\Models\PointRedemption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PointRedemption>
 */
class PointRedemptionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'spend_entry_id' => PointEntry::factory()->spend(100),
            'earn_entry_id' => PointEntry::factory(),
            'points' => 100,
        ];
    }
}
