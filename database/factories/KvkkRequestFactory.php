<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\KvkkRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KvkkRequest>
 */
class KvkkRequestFactory extends Factory
{
    /** An application under KVKK article 11 (10000000146 is a valid test id). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'name' => fake()->firstName().' '.fake()->lastName(),
            'national_id' => '10000000146',
            'email' => fake()->safeEmail(),
            'phone' => '+905'.fake()->numerify('#########'),
            'relation' => 'customer',
            'requests' => ['learn', 'delete'],
            'details' => 'Hesabımdaki kişisel verilerin bir kopyasını ve sipariş kayıtlarım dışındakilerin silinmesini istiyorum.',
            'reply_by' => 'email',
            'declaration' => true,
            'locale' => 'tr',
            'status' => RequestStatus::Received,
            'ip_address' => fake()->ipv4(),
        ];
    }
}
