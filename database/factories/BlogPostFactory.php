<?php

namespace Database\Factories;

use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<BlogPost>
 */
class BlogPostFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        [$tr, $en] = fake()->randomElement([
            ['Mumunuz neden tünel yapıyor?', 'Why does your candle tunnel?'],
            ['Hangi odaya hangi koku?', 'Which scent for which room?'],
            ['Mum kabı nasıl temizlenir?', 'How do you clean a candle vessel?'],
        ]);
        $suffix = fake()->unique()->lexify('??????');

        return [
            'blog_category_id' => BlogCategory::factory(),
            'author_id' => Author::factory(),
            'title' => ['tr' => $tr, 'en' => $en],
            'slug' => ['tr' => Str::slug($tr).'-'.$suffix, 'en' => Str::slug($en).'-'.$suffix],
            'excerpt' => [
                'tr' => 'İlk yakışta 2 saat kuralı ve fitili 5 mm’de tutmanın önemi.',
                'en' => 'The two-hour rule for the first burn and why the wick stays at 5 mm.',
            ],
            'body' => [
                'tr' => '<h2 id="neden">Tünel Neden Oluşur?</h2><p>Yüzeyin tamamı erimeden söndürülen mum, sonraki yakışlarda yalnızca aynı çapta erir.</p>',
                'en' => '<h2 id="neden">Why Does Tunnelling Happen?</h2><p>A candle put out before its whole surface melts will only melt to the same width on later burns.</p>',
            ],
            'reading_minutes' => 4,
            'shape' => 'jar',
            'tone' => 'wax',
            'is_featured' => false,
            'view_count' => 0,
            'published_at' => now()->subWeek(),
        ];
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'published_at' => null,
        ]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (array $attributes) => [
            'published_at' => now()->addWeek(),
        ]);
    }

    public function featured(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_featured' => true,
        ]);
    }
}
