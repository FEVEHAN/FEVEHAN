<?php

namespace App\Domain\Product;

use App\Models\Product;
use Illuminate\Support\Collection;

/**
 * What the shop pairs with a product, written by the team
 * (pages_shop.py › product, layering): “Birlikte Alın” (the product, then
 * what goes with it and why, one sentence each) and “Katmanlayın” (at
 * most two pairs and when to use them). Keyed by the product's Turkish
 * slug; the partners are found the same way, and a partner that is not
 * on sale now is left out (a bundle needs two products to stand).
 */
class Pairings
{
    /**
     * @return array<string, array{bundle?: array{lead: string, items: array<string, string>}, layering?: array<string, string>}>
     */
    private static function editorial(): array
    {
        return [
            'amber-ve-sedir' => [
                'bundle' => [
                    'lead' => __('Bu mumu alanların çoğu yanına bu ikisini de ekledi.'),
                    'items' => [
                        'amber-ve-sedir' => __('Bu ürün.'),
                        'sicak-amber' => __('Aynı amber, difüzörde: gün boyu sürer.'),
                        'beyaz-ada-cayi' => __('Dumanı amberi akşam derinleştirir.'),
                    ],
                ],
                'layering' => [
                    'beyaz-ada-cayi' => __('Akşam için: ada çayının dumanı amberi derinleştirir.'),
                    'yesil-incir' => __('Gündüz için: incirin yeşili sediri hafifletir.'),
                ],
            ],
        ];
    }

    /**
     * The bundle's products (each with its reason) and lead sentence.
     *
     * @return array{lead: string, products: Collection<int, Product>}|null
     */
    public function bundle(Product $product): ?array
    {
        $bundle = self::editorial()[$product->translate('slug', 'tr')]['bundle'] ?? null;

        if ($bundle === null) {
            return null;
        }

        $products = $this->products(array_keys($bundle['items']), $product)
            ->filter(fn (Product $item): bool => $item->is_purchasable)
            ->each(fn (Product $item) => $item->setAttribute('reason', $bundle['items'][$item->translate('slug', 'tr')] ?? null))
            ->values();

        return $products->count() > 1 && $products->first()->is($product)
            ? ['lead' => $bundle['lead'], 'products' => $products]
            : null;
    }

    /**
     * Layering pairs for x-product.layering: [this, other, when].
     *
     * @return list<array{0: Product, 1: Product, 2: string}>
     */
    public function layering(Product $product): array
    {
        $pairs = self::editorial()[$product->translate('slug', 'tr')]['layering'] ?? [];

        return $this->products(array_keys($pairs), $product)
            ->reject(fn (Product $other): bool => $other->is($product))
            ->map(fn (Product $other): array => [$product, $other, $pairs[$other->translate('slug', 'tr')]])
            ->values()
            ->all();
    }

    /**
     * The products by Turkish slug, in the given order; the page's own
     * product is the model already loaded.
     *
     * @param  list<string>  $slugs
     * @return Collection<int, Product>
     */
    private function products(array $slugs, Product $current): Collection
    {
        $found = Product::query()
            ->visible()
            ->withCardData()
            ->where(fn ($query) => collect($slugs)->each(fn (string $slug) => $query->orWhere('slug->tr', $slug)))
            ->get()
            ->keyBy(fn (Product $item): string => (string) $item->translate('slug', 'tr'));

        $found->put((string) $current->translate('slug', 'tr'), $current);

        return collect($slugs)->map(fn (string $slug): ?Product => $found->get($slug))->filter()->values();
    }
}
