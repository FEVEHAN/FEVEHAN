<?php

namespace Database\Factories;

use App\Enums\Availability;
use App\Enums\ProductBadge;
use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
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

        return [
            'type' => ProductType::Candle,
            'name' => $name,
            'slug' => $this->uniqueSlugs($name),
            'notes_summary' => ['tr' => 'Bergamot, amber, sedir', 'en' => 'Bergamot, amber, cedar'],
            'summary' => [
                'tr' => '<p>Soya ve hindistan cevizi mumu karışımı, pamuk fitil; yaklaşık 45 saat yanar.</p>',
                'en' => '<p>A blend of soy and coconut wax with a cotton wick; burns for about 45 hours.</p>',
            ],
            'description' => [
                'tr' => '<p>Sıcak, odunsu ve sakin bir koku. Cam kavanoz yıkanıp yeniden kullanılabilir.</p>',
                'en' => '<p>A warm, woody and calm scent. The glass jar can be washed and reused.</p>',
            ],
            'status' => ProductStatus::Active,
            'availability' => Availability::Available,
            'burn_time' => ['tr' => '45 saat', 'en' => '45 hours'],
            'intensity' => fake()->numberBetween(1, 5),
            'warmth' => fake()->numberBetween(1, 5),
            'spread' => fake()->numberBetween(1, 5),
            'rooms' => ['living', 'bedroom'],
            'shape' => 'jar',
            'tone' => 'wax',
            'rating_avg' => fake()->randomFloat(1, 4, 5),
            'rating_count' => fake()->numberBetween(0, 200),
            'sales_90d' => fake()->numberBetween(0, 500),
            'published_at' => now()->subMonths(3),
        ];
    }

    /** With one default variant (a product needs one to have a price). */
    public function withDefaultVariant(int $price = 125000, ?int $stock = 25, ?int $compareAtPrice = null): static
    {
        return $this->has(
            ProductVariant::factory()->asDefault()->state([
                'price' => $price,
                'stock' => $stock,
                'compare_at_price' => $compareAtPrice,
            ]),
            'variants',
        );
    }

    public function ofType(ProductType $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'shape' => match ($type) {
                ProductType::Candle, ProductType::Accessory => 'jar',
                ProductType::ReedDiffuser => 'diffuser',
                ProductType::RoomSpray => 'bottle',
                ProductType::Incense => 'sticks',
                ProductType::Refill => 'refill',
                ProductType::GiftSet, ProductType::GiftCard, ProductType::EventTicket => 'box',
                ProductType::JarRefill => 'jar',
            },
            'burn_time' => $type->burns() ? $attributes['burn_time'] : null,
            'is_subscribable' => $type === ProductType::Refill,
        ]);
    }

    public function roomSpray(): static
    {
        return $this->ofType(ProductType::RoomSpray);
    }

    public function reedDiffuser(): static
    {
        return $this->ofType(ProductType::ReedDiffuser);
    }

    public function incense(): static
    {
        return $this->ofType(ProductType::Incense);
    }

    public function refill(): static
    {
        return $this->ofType(ProductType::Refill);
    }

    public function giftSet(): static
    {
        return $this->ofType(ProductType::GiftSet);
    }

    public function giftCard(): static
    {
        return $this->ofType(ProductType::GiftCard);
    }

    public function accessory(): static
    {
        return $this->ofType(ProductType::Accessory);
    }

    public function draft(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Draft,
            'published_at' => null,
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ProductStatus::Archived,
        ]);
    }

    public function preorder(?string $date = null): static
    {
        return $this->state(fn (array $attributes) => [
            'availability' => Availability::Preorder,
            'available_at' => $date ?? now()->addWeeks(3)->toDateString(),
        ]);
    }

    public function upcoming(?string $date = null): static
    {
        return $this->state(fn (array $attributes) => [
            'availability' => Availability::Upcoming,
            'available_at' => $date ?? now()->addWeeks(2)->toDateString(),
        ]);
    }

    public function discontinued(): static
    {
        return $this->state(fn (array $attributes) => [
            'availability' => Availability::Discontinued,
        ]);
    }

    public function bestseller(): static
    {
        return $this->state(fn (array $attributes) => [
            'badge' => ProductBadge::Bestseller,
        ]);
    }

    /** Published in the last days: “Yeni”. */
    public function newArrival(): static
    {
        return $this->state(fn (array $attributes) => [
            'badge' => ProductBadge::New,
            'published_at' => now()->subDays(3),
        ]);
    }
}
