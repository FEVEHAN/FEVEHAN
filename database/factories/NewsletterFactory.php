<?php

namespace Database\Factories;

use App\Models\Newsletter;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Newsletter>
 */
class NewsletterFactory extends Factory
{
    /** A draft for the confirmed subscribers. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(4),
            'body' => '<p>'.fake()->sentence(12).'</p>',
        ];
    }
}
