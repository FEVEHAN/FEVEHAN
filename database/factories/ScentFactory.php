<?php

namespace Database\Factories;

use App\Models\Scent;
use App\Models\ScentFamily;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Scent>
 */
class ScentFactory extends Factory
{
    /** @var list<array{0: string, 1: string}> Turkish and English scent words. */
    private const WORDS = [
        ['Amber', 'Amber'], ['Sedir', 'Cedar'], ['Lavanta', 'Lavender'], ['Vanilya', 'Vanilla'], ['Bergamot', 'Bergamot'],
        ['Gül', 'Rose'], ['Yasemin', 'Jasmine'], ['İncir', 'Fig'], ['Paçuli', 'Patchouli'], ['Tütün', 'Tobacco'],
        ['Misk', 'Musk'], ['Nergis', 'Narcissus'], ['Bal', 'Honey'], ['Okaliptüs', 'Eucalyptus'],
    ];

    /** @return array{tr: string, en: string} */
    private function scentName(): array
    {
        [$first, $second] = fake()->randomElements(self::WORDS, 2);

        return ['tr' => $first[0].' ve '.$second[0], 'en' => $first[1].' and '.$second[1]];
    }

    /** @return array{tr: string, en: string} */
    private function uniqueSlugs(array $name): array
    {
        $suffix = fake()->unique()->lexify('??????');

        return ['tr' => Str::slug($name['tr']).'-'.$suffix, 'en' => Str::slug($name['en']).'-'.$suffix];
    }

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $name = $this->scentName();
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => $name,
            'slug' => ['tr' => Str::slug($name['tr']).'-kokusu-'.$suffix, 'en' => Str::slug($name['en']).'-scent-'.$suffix],
            'lead' => [
                'tr' => 'Aynı koku mum, difüzör, dolum ve oda spreyi olarak.',
                'en' => 'The same scent as a candle, diffuser, refill and room spray.',
            ],
            'scent_family_id' => null,
            'shape' => 'jar',
            'tone' => 'clay',
            'is_active' => true,
        ];
    }

    public function inFamily(?ScentFamily $family = null): static
    {
        return $this->state(fn (array $attributes) => [
            'scent_family_id' => $family?->getKey() ?? ScentFamily::factory(),
        ]);
    }
}
