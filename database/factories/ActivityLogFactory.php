<?php

namespace Database\Factories;

use App\Models\ActivityLog;
use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActivityLog>
 */
class ActivityLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'event' => 'updated',
            'subject_type' => (new Page)->getMorphClass(),
            'subject_id' => fake()->numberBetween(1, 500),
            'subject_label' => fake()->word(),
            'changes' => ['title' => ['old' => 'a', 'new' => 'b']],
        ];
    }
}
