<?php

namespace Database\Factories;

use App\Models\ScentNote;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ScentNote>
 */
class ScentNoteFactory extends Factory
{
    /** @var list<array{0: string, 1: string}> */
    private const NOTES = [
        ['Sedir', 'Cedar'], ['Bergamot', 'Bergamot'], ['Amber', 'Amber'], ['Lavanta', 'Lavender'], ['Gül', 'Rose'],
        ['Vanilya', 'Vanilla'], ['Paçuli', 'Patchouli'], ['Misk', 'Musk'], ['Yasemin', 'Jasmine'], ['Kakule', 'Cardamom'],
    ];

    /** @return array<string, mixed> */
    public function definition(): array
    {
        [$tr, $en] = fake()->randomElement(self::NOTES);
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => ['tr' => $tr, 'en' => $en],
            'slug' => ['tr' => Str::slug($tr).'-'.$suffix, 'en' => Str::slug($en).'-'.$suffix],
            'tier' => fake()->numberBetween(0, 2),
            'lead' => [
                'tr' => 'Kuru, temiz ve hafif reçineli bir koku.',
                'en' => 'A dry, clean and slightly resinous scent.',
            ],
            'is_published' => true,
            'sort' => 0,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => false,
        ]);
    }
}
