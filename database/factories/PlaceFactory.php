<?php

namespace Database\Factories;

use App\Models\District;
use App\Models\Place;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Place>
 */
class PlaceFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'id' => fake()->unique()->numberBetween(3000000, 3999999),
            'district_id' => District::factory(),
            'name' => fake()->randomElement(['Caferağa', 'Moda', 'Esentepe', 'Kızılay', 'Alsancak', 'Kültür', 'Yalıkavak', 'Fevzi Çakmak']),
            'postal_code' => fake()->numerify('#####'),
        ];
    }

    /** A village: its name ends in “Köyü”. */
    public function village(): static
    {
        return $this->state(fn (array $attributes) => [
            'name' => fake()->randomElement(['Akdere', 'Yeşilyurt', 'Çamlıca', 'Karaağaç']).' Köyü',
        ]);
    }
}
