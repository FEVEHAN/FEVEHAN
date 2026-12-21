<?php

namespace Database\Factories;

use App\Models\AssistantConversation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AssistantConversation>
 */
class AssistantConversationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'token' => (string) Str::uuid(),
            'user_id' => null,
            'contact_request_id' => null,
            'locale' => 'tr',
            'messages' => [['role' => 'customer', 'text' => fake()->sentence()]],
        ];
    }
}
