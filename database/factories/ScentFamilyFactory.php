<?php

namespace Database\Factories;

use App\Enums\ScentFamilyKey;
use App\Models\ScentFamily;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ScentFamily>
 */
class ScentFamilyFactory extends Factory
{
    /** @var array<string, array{tr: string, en: string}> */
    private const NAMES = [
        'woody' => ['tr' => 'Odunsu', 'en' => 'Woody'],
        'floral' => ['tr' => 'Çiçeksi', 'en' => 'Floral'],
        'fresh' => ['tr' => 'Taze', 'en' => 'Fresh'],
        'spicy' => ['tr' => 'Baharatlı', 'en' => 'Spicy'],
        'sweet' => ['tr' => 'Tatlı', 'en' => 'Sweet'],
        'citrus' => ['tr' => 'Narenciye', 'en' => 'Citrus'],
        'smoky' => ['tr' => 'İsli', 'en' => 'Smoky'],
        'herbal' => ['tr' => 'Bitkisel', 'en' => 'Herbal'],
    ];

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => fn (): ScentFamilyKey => fake()->unique()->randomElement($this->freeKeys()),
            'name' => fn (array $attributes): array => self::NAMES[$this->keyOf($attributes['key'])->value],
            'notes' => ['tr' => 'Sedir, sandal ağacı, amber', 'en' => 'Cedar, sandalwood, amber'],
            'neighbours' => ['spicy', 'smoky', 'sweet'],
            'sort' => 0,
        ];
    }

    public function key(ScentFamilyKey $key): static
    {
        return $this->state(fn (array $attributes) => [
            'key' => $key,
        ]);
    }

    /**
     * Family keys no row holds yet (the key is unique; there are eight).
     *
     * @return list<ScentFamilyKey>
     */
    private function freeKeys(): array
    {
        $taken = ScentFamily::query()->pluck('key')
            ->map(fn (mixed $key): string => $key instanceof ScentFamilyKey ? $key->value : (string) $key)
            ->all();

        return array_values(array_filter(
            ScentFamilyKey::cases(),
            fn (ScentFamilyKey $key): bool => ! in_array($key->value, $taken, true),
        ));
    }

    private function keyOf(mixed $key): ScentFamilyKey
    {
        return $key instanceof ScentFamilyKey ? $key : ScentFamilyKey::from((string) $key);
    }
}
