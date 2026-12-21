<?php

namespace Database\Factories;

use App\Models\BlogCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogCategory>
 */
class BlogCategoryFactory extends Factory
{
    /** @var list<array{0: string, 1: string, 2: string}> */
    private const NAMES = [
        ['Bakım', 'Care', 'flame'], ['Rehber', 'Guides', 'compass'], ['Koku', 'Scent', 'drop'], ['Hediye', 'Gifts', 'gift'],
    ];

    /** @return array<string, mixed> */
    public function definition(): array
    {
        [$tr, $en, $icon] = fake()->randomElement(self::NAMES);
        $suffix = fake()->unique()->lexify('??????');

        return [
            'name' => ['tr' => $tr, 'en' => $en],
            'slug' => ['tr' => Str::slug($tr).'-'.$suffix, 'en' => Str::slug($en).'-'.$suffix],
            'description' => [
                'tr' => 'Mumun, difüzörün ve tütsünün daha uzun ve temiz kullanılması.',
                'en' => 'Using candles, diffusers and incense longer and more cleanly.',
            ],
            'icon' => $icon,
            'sort' => 0,
        ];
    }
}
