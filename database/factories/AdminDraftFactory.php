<?php

namespace Database\Factories;

use App\Models\AdminDraft;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminDraft>
 */
class AdminDraftFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'page' => 'admin/blog-posts/'.fake()->numberBetween(1, 99).'/edit',
            'data' => ['title' => ['tr' => fake()->sentence(3)]],
        ];
    }
}
