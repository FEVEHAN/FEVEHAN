<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /** @var list<array{0: string, 1: string}> */
    private const NAMES = [
        ['Mum', 'Candles'], ['Oda Kokusu', 'Room Fragrance'], ['Tütsü', 'Incense'], ['Difüzör', 'Diffusers'],
        ['Hediye Seti', 'Gift Sets'], ['Aksesuar', 'Accessories'],
    ];

    /** @return array<string, mixed> */
    public function definition(): array
    {
        [$tr, $en] = fake()->randomElement(self::NAMES);
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => ['tr' => $tr, 'en' => $en],
            'slug' => ['tr' => Str::slug($tr).'-'.$suffix, 'en' => Str::slug($en).'-'.$suffix],
            'lead' => [
                'tr' => 'Evin her odası için kalıcı koku.',
                'en' => 'Lasting scent for every room of the home.',
            ],
            'shape' => 'jar',
            'tone' => 'wax',
            'sort' => 0,
            'is_active' => true,
        ];
    }

    /** A subcategory: its address is parent/child. */
    public function childOf(Category $parent): static
    {
        return $this->state(fn (array $attributes) => [
            'parent_id' => $parent->getKey(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
