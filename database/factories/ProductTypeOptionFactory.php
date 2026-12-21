<?php

namespace Database\Factories;

use App\Enums\ProductType;
use App\Models\ProductTypeOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductTypeOption>
 */
class ProductTypeOptionFactory extends Factory
{
    /** A type the owner added: no key, one of the built-in behaviours. @return array<string, mixed> */
    public function definition(): array
    {
        $name = 'Tür '.fake()->unique()->numerify('####');

        return [
            'behavior' => ProductType::Candle,
            'name' => ['tr' => $name, 'en' => $name],
            'sort' => 100,
        ];
    }
}
