<?php

namespace Database\Factories;

use App\Enums\NotificationStatus;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NotificationLog>
 */
class NotificationLogFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'template' => 'order-confirmation',
            'channel' => 'mail',
            'status' => NotificationStatus::Sent,
            'event_key' => 'order-confirmation:'.fake()->unique()->uuid(),
            'sent_at' => now(),
        ];
    }
}
