<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\Slug;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Slug>
 */
class SlugFactory extends Factory
{
    /**
     * A slug row for a product. Products write their own slugs when saved;
     * this one replaces the product's row in its language.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'locale' => 'tr',
            'slug' => 'urun-'.fake()->unique()->lexify('??????'),
            'sluggable_type' => (new Product)->getMorphClass(),
            'sluggable_id' => Product::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (Slug $slug): void {
            Slug::query()
                ->where('sluggable_type', $slug->sluggable_type)
                ->where('sluggable_id', $slug->sluggable_id)
                ->where('locale', $slug->locale)
                ->delete();
        });
    }
}
