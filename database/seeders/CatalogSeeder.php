<?php

namespace Database\Seeders;

use App\Domain\Content\EditorText;
use App\Domain\Media\ImageVariants;
use App\Enums\GiftOccasion;
use App\Enums\ReviewStatus;
use App\Http\Controllers\Shop\GiftGuideController;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductVariant;
use App\Models\Review;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use Database\Seeders\Concerns\ReadsSeedData;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * The whole catalogue of the design system (data.py › PRODUCTS, SETS,
 * LAUNCHES, ROOM, ACCESSORIES; COLLECTIONS; FAMILIES; the notes of
 * pages_content › NOTES and of every product; NOTE_PAGES › Sedir; the scent
 * page Amber ve Sedir; pages_shop › PRODUCT_CONTENT, REVIEWS, QA), in
 * Turkish and English. Saving through the models writes the slugs table
 * and the search text.
 */
class CatalogSeeder extends Seeder
{
    use ReadsSeedData;

    /** @var array<string, int> family key => id */
    private array $families = [];

    /** @var array<string, int> Turkish note name => id */
    private array $notes = [];

    /** @var array<string, int> category key (Turkish slug) => id */
    private array $categories = [];

    /** @var array<string, int> scent key => id */
    private array $scents = [];

    /** @var array<string, Product> Turkish slug => product */
    private array $products = [];

    public function run(): void
    {
        $data = $this->seedData('catalog');

        $this->seedFamilies($data['families']);
        $this->seedNotes($data['notes']);
        $this->seedCategories($data['categories']);
        $this->seedScents($data['scents']);
        $this->seedProducts($data['products']);
        $this->seedReviews($data['reviews']);
        $this->seedQuestions($data['questions']);
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedFamilies(array $rows): void
    {
        foreach ($rows as $row) {
            $family = ScentFamily::query()->create([
                'key' => $row['key'],
                'name' => $row['name'],
                'notes' => $row['notes'],
                'neighbours' => $row['neighbours'],
                'sort' => $row['sort'],
            ]);

            $this->families[$row['key']] = $family->getKey();
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedNotes(array $rows): void
    {
        foreach ($rows as $row) {
            $note = ScentNote::query()->create([
                'name' => $row['name'],
                'slug' => $row['slug'],
                'scent_family_id' => $this->families[$row['family']] ?? null,
                'tier' => $row['tier'],
                'lead' => $row['lead'],
                'content' => $row['content'],
                'sort' => $row['sort'],
                'seo_description' => $row['seo_description'] ?? $row['lead'],
            ]);

            $this->notes[$row['name']['tr']] = $note->getKey();
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedCategories(array $rows): void
    {
        foreach ($rows as $row) {
            $category = Category::query()->create([
                'parent_id' => $row['parent'] !== null ? $this->categories[$row['parent']] : null,
                'name' => $row['name'],
                'slug' => $row['slug'],
                'lead' => $row['lead'],
                'guide' => $row['guide'],
                'faq' => $row['faq'],
                'shape' => $row['shape'],
                'tone' => $row['tone'],
                'sort' => $row['sort'],
                'seo_description' => $row['lead'],
            ]);

            $this->categories[$row['key']] = $category->getKey();
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedScents(array $rows): void
    {
        foreach ($rows as $row) {
            $scent = Scent::query()->create([
                'name' => $row['name'],
                'slug' => $row['slug'],
                'lead' => $row['lead'],
                'content' => $row['content'],
                'scent_family_id' => $this->families[$row['family']] ?? null,
                'shape' => $row['shape'],
                'tone' => $row['tone'],
                'seo_description' => $row['seo_description'],
            ]);

            $this->scents[$row['key']] = $scent->getKey();
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedProducts(array $rows): void
    {
        foreach ($rows as $row) {
            $details = $row['details'];

            if ($row['set_items'] !== null) {
                foreach (array_keys($details) as $locale) {
                    $details[$locale]['set_items'] = $row['set_items'];
                }
            }

            $product = Product::query()->create([
                'category_id' => $row['category'] !== null ? $this->categories[$row['category']] : null,
                'scent_id' => $row['scent'] !== null ? $this->scents[$row['scent']] : null,
                'scent_family_id' => $row['family'] !== null ? ($this->families[$row['family']] ?? null) : null,
                'type' => $row['type'],
                'kind_name' => $row['kind_name'],
                'name' => $row['name'],
                'slug' => $row['slug'],
                'notes_summary' => $row['notes_summary'],
                'summary' => array_map(EditorText::html(...), $row['summary'] ?? []),
                'description' => array_map(EditorText::html(...), $row['description'] ?? []),
                'details' => $details,
                'status' => $row['status'],
                'availability' => $row['availability'],
                'available_at' => $row['available_at'],
                'badge' => $row['badge'],
                'burn_time' => $row['burn_time'],
                'intensity' => $row['intensity'],
                'warmth' => $row['warmth'],
                'spread' => $row['spread'],
                'rooms' => $row['rooms'],
                'occasions' => self::occasions((string) ($row['slug']['tr'] ?? '')),
                'shape' => $row['shape'],
                'tone' => $row['tone'],
                'alt_tone' => $row['alt_tone'],
                'rating_avg' => $row['rating_avg'],
                'rating_count' => $row['rating_count'],
                'sales_90d' => $row['sales_90d'],
                'is_subscribable' => $row['is_subscribable'],
                'is_personalizable' => $row['is_personalizable'],
                'sort' => $row['sort'],
                'published_at' => $row['published_at'],
                'seo_description' => $row['summary'],
            ]);

            foreach ($row['variants'] as $variant) {
                $product->variants()->create($variant);
            }

            foreach ($row['images'] as $sort => $image) {
                $product->images()->create($image + ['sort' => $sort]);
                $this->shareWithPanel((string) ($image['path'] ?? ''));
            }

            $notes = [];

            foreach ($row['notes'] as $note) {
                $notes[$this->notes[$note['note']]] = ['tier' => $note['tier'], 'sort' => $note['sort']];
            }

            $product->notes()->attach($notes);

            $this->products[$row['slug']['tr']] = $product;
        }
    }

    /**
     * The public reviews of the design system (pages_shop › REVIEWS,
     * pages_promo › REVIEWS): published, without an order (written before
     * the shop moved here); their photos are the product's own picture.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function seedReviews(array $rows): void
    {
        foreach ($rows as $row) {
            $product = $this->products[$row['product']];
            $date = Carbon::parse($row['date'])->setTime(12, 0);
            $variant = $this->variantFor($product, $row['variant']['tr'] ?? null);
            $photo = $product->images()->value('path');

            Review::query()->forceCreate([
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'variant_name' => $row['variant'],
                'rating' => $row['rating'],
                'title' => $row['title'],
                'body' => $row['body'],
                'photos' => $row['photos'] > 0 && $photo !== null ? array_fill(0, $row['photos'], $photo) : null,
                'status' => ReviewStatus::Published,
                'published_at' => $date,
                'reply' => $row['reply'],
                'replied_at' => $row['reply'] !== null ? $date->copy()->addDay() : null,
                'author_name' => $row['author'],
                'is_verified' => $row['verified'],
                'helpful_count' => $row['helpful'],
                'unhelpful_count' => $row['unhelpful'],
                'locale' => 'tr',
                'created_at' => $date,
                'updated_at' => $date,
            ]);
        }
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function seedQuestions(array $rows): void
    {
        foreach ($rows as $row) {
            $date = Carbon::parse($row['date'])->setTime(11, 0);

            ProductQuestion::query()->forceCreate([
                'product_id' => $this->products[$row['product']]->getKey(),
                'question' => $row['question'],
                'answer' => $row['answer'],
                'status' => ReviewStatus::Published,
                'answered_at' => $date->copy()->addHours(3),
                'locale' => 'tr',
                'created_at' => $date,
                'updated_at' => $date,
            ]);
        }
    }

    /** The variant a review names ("Orta · 220 g" → the 220 g variant). */
    private function variantFor(Product $product, ?string $label): ?ProductVariant
    {
        if ($label === null) {
            return null;
        }

        $size = trim((string) last(explode('·', $label)));

        return $product->variants()->get()->first(
            fn (ProductVariant $variant): bool => $variant->translate('name', 'tr') === $size,
        );
    }

    /** The gift guide's shelves as the list filter's occasions. @return list<string>|null */
    private static function occasions(string $slug): ?array
    {
        $occasions = [
            'anneye' => GiftOccasion::MothersDay,
            'sevgiliye' => GiftOccasion::Valentines,
            'yeni-eve' => GiftOccasion::NewHome,
            'is-arkadasina' => GiftOccasion::ThankYou,
        ];
        $fits = collect(GiftGuideController::RECIPIENTS)
            ->filter(fn (array $recipient): bool => in_array($slug, $recipient['slugs'], true))
            ->map(fn (array $recipient): string => $occasions[$recipient['key']]->value)
            ->values()
            ->all();

        return $fits === [] ? null : $fits;
    }

    /** The shipped drawing also on the upload disk: the panel's image field only keeps a file it finds there. */
    private function shareWithPanel(string $path): void
    {
        $disk = Storage::disk(ImageVariants::DISK);

        if (str_starts_with($path, 'assets/') && is_file(public_path($path)) && ! $disk->exists($path)) {
            $disk->put($path, (string) file_get_contents(public_path($path)));
        }
    }
}
