<?php

namespace Database\Factories;

use App\Domain\Orders\RecordNumber;
use App\Models\RecordCounter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecordCounter>
 */
class RecordCounterFactory extends Factory
{
    /** This year's counter of a yearly prefix (one row per prefix and year). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'prefix' => fake()->unique()->randomElement(array_values(array_diff(array_keys(RecordNumber::PREFIXES), RecordNumber::YEARLESS))),
            'year' => (int) now()->format('Y'),
            'value' => fake()->numberBetween(1, 400),
        ];
    }

    /** The customer number counter: no year. */
    public function customers(): static
    {
        return $this->state(fn (array $attributes) => [
            'prefix' => 'MUS',
            'year' => 0,
        ]);
    }
}
