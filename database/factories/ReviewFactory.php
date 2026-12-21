<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /** A published five-star review. @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'rating' => 5,
            'title' => fake()->randomElement(['Tam kış kokusu', 'Banyoda harika', 'Hediye için aldım']),
            'body' => fake()->randomElement([
                'Salonda iki saat yaktım, kapattıktan sonra bile koku kaldı. İsli değil, temiz yanıyor.',
                'Küçük banyoda bile boğmuyor; koku sabah akşam aynı.',
                'Paketlemesi çok özenliydi; kokusu tam tarif edildiği gibi.',
            ]),
            'status' => ReviewStatus::Published,
            'published_at' => now()->subDays(2),
            'author_name' => fake()->firstName().' '.mb_substr(fake()->lastName(), 0, 1).'.',
            'is_verified' => true,
            'helpful_count' => 0,
            'unhelpful_count' => 0,
            'locale' => 'tr',
        ];
    }

    public function rating(int $stars): static
    {
        return $this->state(fn (array $attributes) => [
            'rating' => $stars,
        ]);
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReviewStatus::Pending,
            'published_at' => null,
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReviewStatus::Rejected,
            'published_at' => null,
            'reject_reason' => 'Ürünle ilgili değil.',
        ]);
    }

    public function withPhotos(int $count = 1): static
    {
        return $this->state(fn (array $attributes) => [
            'photos' => array_fill(0, $count, 'assets/media/gul-oda-kokusu-1.png'),
        ]);
    }
}
