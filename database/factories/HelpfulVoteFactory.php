<?php

namespace Database\Factories;

use App\Models\HelpfulVote;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<HelpfulVote>
 */
class HelpfulVoteFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'page' => fake()->unique()->slug(2),
            'locale' => 'tr',
            'is_helpful' => true,
            'voter' => Str::random(40),
        ];
    }
}
