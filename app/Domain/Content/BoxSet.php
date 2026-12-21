<?php

namespace App\Domain\Content;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Build your own set (design-system/src/pages_services.py › box_builder;
 * decision 0097): the customer picks a fixed number of products (three)
 * from a short list grouped by type; the set comes in one gift box with a
 * note card and the set discount (15 %) applies to the three products.
 *
 * The groups are the panel's setting `box_builder` (['groups' => [['title'
 * => 'Kokulu Mum' or ['tr' => …, 'en' => …], 'products' => [Turkish slugs]],
 * …]]), else the design system's list. The size and the discount are
 * config('shop.box_set'). Only products that can go in the cart now are
 * offered. Used by the page (Livewire BoxBuilder) and the form's handler
 * (FormController::boxBuilder), so both offer and accept the same products.
 */
class BoxSet
{
    use LoadsProductsBySlug;

    /** The design system's groups: title (translation key) and Turkish slugs. */
    public const DEFAULT_GROUPS = [
        ['title' => 'Kokulu Mum', 'products' => ['amber-ve-sedir', 'siyah-tutun', 'beyaz-kil']],
        ['title' => 'Difüzör ve Sprey', 'products' => ['kuru-gul', 'sicak-amber', 'yesil-incir', 'bal-ve-vanilya']],
        ['title' => 'Tütsü', 'products' => ['beyaz-ada-cayi', 'yesil-cay', 'paculi']],
    ];

    /** Box types: the kraft box is free, the wooden one costs config('shop.gift_wrap.box_price'). */
    public const BOX_TYPES = ['kraft', 'wooden'];

    /** @var list<array{title: string, products: Collection<int, Product>}>|null */
    private ?array $groups = null;

    /** Products in a set. */
    public function size(): int
    {
        return (int) config('shop.box_set.size', 3);
    }

    /** Set discount, whole percent. */
    public function discount(): int
    {
        return (int) config('shop.box_set.discount', 15);
    }

    /**
     * The groups in the page's language, each with its products on sale.
     *
     * @return list<array{title: string, products: Collection<int, Product>}>
     */
    public function groups(): array
    {
        if ($this->groups !== null) {
            return $this->groups;
        }

        $setting = (array) Setting::get('box_builder', []);
        $groups = array_values(array_filter((array) ($setting['groups'] ?? []), 'is_array')) ?: self::DEFAULT_GROUPS;
        $products = $this->productsBySlug(array_values(array_unique(array_merge(...array_map(
            fn (array $group): array => array_values((array) ($group['products'] ?? [])),
            $groups,
        )))))->filter(fn (Product $product): bool => $product->is_purchasable)
            ->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));

        return $this->groups = array_values(array_filter(array_map(fn (array $group): array => [
            'title' => $this->title($group['title'] ?? ''),
            'products' => collect((array) ($group['products'] ?? []))
                ->map(fn (mixed $slug): ?Product => $products->get((string) $slug))
                ->filter()
                ->values(),
        ], $groups), fn (array $group): bool => $group['products']->isNotEmpty()));
    }

    /**
     * Every product offered, keyed by Turkish slug.
     *
     * @return Collection<string, Product>
     */
    public function products(): Collection
    {
        return collect($this->groups())
            ->flatMap(fn (array $group): Collection => $group['products'])
            ->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));
    }

    /**
     * The slugs a form may send, keyed by either language's slug, valued by
     * the Turkish one (the form posts the Turkish slug; an English one is
     * accepted too).
     *
     * @return array<string, string>
     */
    public function slugMap(): array
    {
        $map = [];

        foreach ($this->products() as $turkish => $product) {
            foreach ($product->getTranslations('slug') as $slug) {
                if (is_string($slug) && $slug !== '') {
                    $map[$slug] = $turkish;
                }
            }
        }

        return $map;
    }

    /**
     * Picked slugs cleaned: known products only, each once, in the order
     * picked (Turkish slugs).
     *
     * @param  array<int, mixed>  $slugs
     * @return list<string>
     */
    public function clean(array $slugs): array
    {
        $map = $this->slugMap();

        return array_values(array_unique(array_filter(array_map(
            fn (mixed $slug): ?string => is_string($slug) ? ($map[$slug] ?? null) : null,
            $slugs,
        ))));
    }

    /** A group title: a translation key, or the panel's {"tr": …, "en": …}. */
    private function title(mixed $title): string
    {
        if (is_array($title)) {
            return (string) ($title[app()->getLocale()] ?? $title['tr'] ?? reset($title) ?: '');
        }

        return __((string) $title);
    }
}
