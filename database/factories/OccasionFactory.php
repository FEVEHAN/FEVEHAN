<?php

namespace Database\Factories;

use App\Models\Occasion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Occasion>
 */
class OccasionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => 'gun_'.fake()->unique()->numberBetween(100, 99999999),
            'name' => ['tr' => 'Anneler Günü', 'en' => 'Mother’s Day'],
            'description' => ['tr' => 'Mayıs’ın ikinci pazarı', 'en' => 'The second Sunday of May'],
            'next_date' => now()->addMonths(2)->toDateString(),
            'icon' => 'gift',
            'default_on' => true,
            'sort' => 0,
        ];
    }
}
