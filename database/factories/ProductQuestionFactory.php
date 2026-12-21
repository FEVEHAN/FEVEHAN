<?php

namespace Database\Factories;

use App\Enums\ReviewStatus;
use App\Models\Product;
use App\Models\ProductQuestion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductQuestion>
 */
class ProductQuestionFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'author_name' => fake()->firstName().' '.mb_substr(fake()->lastName(), 0, 1).'.',
            'email' => fake()->safeEmail(),
            'locale' => 'tr',
            'question' => fake()->randomElement([
                'Evcil hayvanlı evde kullanılabilir mi?',
                'Kavanoz bitince yeniden doldurulabilir mi?',
                'Koku kapalı odada ne kadar kalır?',
            ]),
            'answer' => null,
            'status' => ReviewStatus::Pending,
            'helpful_count' => 0,
        ];
    }

    /** Answered and on the product page. */
    public function answered(): static
    {
        return $this->state(fn (array $attributes) => [
            'answer' => 'Evet. Havalandırılan bir odada, çocukların ve evcil hayvanların ulaşamayacağı yerde kullanın.',
            'status' => ReviewStatus::Published,
            'answered_at' => now(),
        ]);
    }
}
