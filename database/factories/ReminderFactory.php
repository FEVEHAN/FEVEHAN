<?php

namespace Database\Factories;

use App\Models\Reminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reminder>
 */
class ReminderFactory extends Factory
{
    /** A personal day, every year, a week before. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'kind' => 'personal',
            'title' => 'Annemin Doğum Günü',
            'recipient' => 'Annem',
            'remind_on' => now()->addMonths(2)->toDateString(),
            'repeats_yearly' => true,
            'days_before' => 7,
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
