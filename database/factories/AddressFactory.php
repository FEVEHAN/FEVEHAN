<?php

namespace Database\Factories;

use App\Enums\BillingType;
use App\Models\Address;
use App\Models\City;
use App\Models\District;
use App\Models\Place;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Address>
 */
class AddressFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'title' => fake()->randomElement(['Ev', 'İş', 'Annemler', 'Yazlık']),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'phone' => '+905'.fake()->numerify('#########'),
            'phone_country' => 'TR',
            'city_id' => City::factory(),
            'district_id' => fn (array $attributes) => District::factory()->state(['city_id' => $attributes['city_id']]),
            'place_id' => fn (array $attributes) => Place::factory()->state(['district_id' => $attributes['district_id']]),
            'line' => fake()->randomElement(['Moda Cad.', 'Bahariye Cad.', 'Atatürk Bulvarı', 'Cumhuriyet Sok.']).' No.: '.fake()->numberBetween(1, 120).' D.: '.fake()->numberBetween(1, 20),
            'postal_code' => fake()->numerify('#####'),
            'billing_type' => BillingType::Individual,
            'is_default' => false,
            'is_billing_default' => false,
        ];
    }

    public function asDefault(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_default' => true,
            'is_billing_default' => true,
        ]);
    }

    /** A company invoice address (VKN 1234567890 passes the tax id check). */
    public function corporate(): static
    {
        return $this->state(fn (array $attributes) => [
            'billing_type' => BillingType::Corporate,
            'company' => fake()->company(),
            'tax_office' => 'Kadıköy',
            'tax_number' => '1234567890',
            'e_invoice' => false,
        ]);
    }
}
