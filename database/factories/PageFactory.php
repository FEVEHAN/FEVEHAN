<?php

namespace Database\Factories;

use App\Models\Page;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Page>
 */
class PageFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'key' => 'sayfa-'.fake()->unique()->numberBetween(100, 99999999),
            'title' => ['tr' => 'Kullanım Koşulları', 'en' => 'Terms of Use'],
            'description' => [
                'tr' => 'Siteyi kullanırken geçerli olan kurallar.',
                'en' => 'The rules that apply when you use the site.',
            ],
            'body' => [
                'tr' => '<h2 id="m1">1. Taraflar</h2><p>Bu koşullar siteyi kullanan herkes için geçerlidir.</p>',
                'en' => '<h2 id="m1">1. Parties</h2><p>These terms apply to everyone who uses the site.</p>',
            ],
            'updated_label' => ['tr' => '16 Aralık 2026', 'en' => '16 December 2026'],
            'version' => '1.0',
            'effective_at' => now()->toDateString(),
            'history' => [],
            'is_published' => true,
        ];
    }

    public function unpublished(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_published' => false,
        ]);
    }
}
