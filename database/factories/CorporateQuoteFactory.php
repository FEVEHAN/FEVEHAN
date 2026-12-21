<?php

namespace Database\Factories;

use App\Enums\RequestStatus;
use App\Models\CorporateQuote;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CorporateQuote>
 */
class CorporateQuoteFactory extends Factory
{
    /** A quote for 60 gifts (the 50–99 tier). @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'company' => fake()->company(),
            'name' => fake()->firstName().' '.fake()->lastName(),
            'email' => fake()->companyEmail(),
            'phone' => '+905'.fake()->numerify('#########'),
            'phone_country' => 'TR',
            'quantity' => 60,
            'budget_per_person' => 120000,
            'delivery_date' => now()->addMonth()->toDateString(),
            'logo_print' => true,
            'products' => ['gul-oda-kokusu', 'mango-oda-kokusu'],
            'message' => 'Yılbaşı için çalışanlarımıza hediye seti düşünüyoruz.',
            'marketing_consent' => false,
            'locale' => 'tr',
            'status' => RequestStatus::Received,
            'ip_address' => fake()->ipv4(),
        ];
    }
}
