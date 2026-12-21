<?php

namespace Database\Factories;

use App\Models\TextOverride;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TextOverride>
 */
class TextOverrideFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $source = 'Bizimle Çalışmak '.fake()->unique()->numberBetween(1, 9999999);

        return [
            'locale' => 'tr',
            'source_hash' => sha1($source),
            'source' => $source,
            'value' => 'Ekibimize Katılın',
        ];
    }
}
