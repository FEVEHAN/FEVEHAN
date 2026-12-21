<?php

namespace Database\Factories;

use App\Models\AdminNote;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AdminNote>
 */
class AdminNoteFactory extends Factory
{
    /** A note on an order by a panel user. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'notable_type' => Order::class,
            'notable_id' => Order::factory(),
            'user_id' => User::factory()->admin(),
            'body' => 'Müşteri telefonda teslimatın cumartesiye kalmamasını rica etti.',
        ];
    }
}
