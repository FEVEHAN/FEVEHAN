<?php

namespace Database\Factories;

use App\Models\Author;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Author>
 */
class AuthorFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => ['tr' => 'Atölye Ekibi', 'en' => 'Workshop Team'],
            'slug' => ['tr' => 'atolye-ekibi-'.$suffix, 'en' => 'workshop-team-'.$suffix],
            'role' => ['tr' => 'Koku Tasarımı', 'en' => 'Scent Design'],
            'bio' => [
                'tr' => 'Kokuları tasarlayan, mumları döken ve paketleyen ekip.',
                'en' => 'The team who design the scents, pour the candles and pack them.',
            ],
            'members' => null,
            'shape' => 'jar',
            'tone' => 'clay',
            'sort' => 0,
        ];
    }
}
