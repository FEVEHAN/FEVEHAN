<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\ContactRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContactRequest>
 */
class ContactRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => fake()->safeEmail(),
            'phone' => '+905'.fake()->numerify('#########'),
            'topic' => fake()->randomElement(['order', 'return', 'payment', 'product', 'other']),
            'message' => 'Siparişim ne zaman kargoya verilecek? Yılbaşından önce elimde olması gerekiyor.',
            'locale' => 'tr',
            'status' => RequestStatus::Received,
            'ip_address' => fake()->ipv4(),
        ];
    }

    public function answered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => RequestStatus::Answered,
            'answered_at' => now(),
        ]);
    }
}
