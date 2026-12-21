<?php

namespace Database\Factories;

use App\Models\SearchLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SearchLog>
 */
class SearchLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $word = fake()->word();

        return [
            'phrase' => $word,
            'query' => $word,
            'results_count' => fake()->numberBetween(0, 20),
            'locale' => 'tr',
        ];
    }
}
