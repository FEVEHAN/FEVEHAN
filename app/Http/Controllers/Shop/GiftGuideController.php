<?php

namespace App\Http\Controllers\Shop;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\Setting;
use App\View\Storefront;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Gift guide (/hediye-rehberi/; pages_shop.py › gift_guide; decision 0117),
 * public and indexed: the page people land on from “yılbaşı hediyesi”,
 * “anneye hediye”. In the order they ask: who is it for (tiles with the
 * lowest price, each jumping to its shelf), how much (budget bands counted
 * from the catalogue, and the gift card), what if they do not like it (the
 * safe choices), what every gift gets, the questions (FAQPage), then the
 * corporate offer. The last order day is said once, in the alert
 * (decision 0115).
 *
 * The season (name, day, last order, cut-off, last day for labels) is the
 * setting `season`; the gift card, wrapping and label figures are config
 * (shop.gift_card, shop.gift_wrap, shop.label); the shelves are RECIPIENTS
 * (data.py › GIFT_FOR). Nothing sold out or hidden is suggested; a shelf
 * left empty is not drawn.
 */
class GiftGuideController
{
    /**
     * Who the gift is for (data.py › GIFT_FOR): the anchor, icon, tile name,
     * shelf title (the search phrase), lead, the tile's short line and the
     * products by their Turkish slug, in order.
     *
     * @var list<array{key: string, icon: string, name: string, title: string, lead: string, short: string, slugs: list<string>}>
     */
    public const RECIPIENTS = [
        ['key' => 'anneye', 'icon' => 'heart', 'name' => 'Anneye', 'title' => 'Anneye Hediye',
            'lead' => 'Evini özenle düzenleyen, çiçeksi ve yumuşak kokuları sevene.', 'short' => 'Çiçeksi ve yumuşak',
            'slugs' => ['kuru-gul', 'beyaz-kil', 'bal-ve-vanilya', 'sicak-amber']],
        ['key' => 'sevgiliye', 'icon' => 'flame', 'name' => 'Sevgiliye', 'title' => 'Sevgiliye Hediye',
            'lead' => 'Akşam mum yakmayı sevene: amber, tütün ve gül gibi sıcak, derin kokular.', 'short' => 'Sıcak ve derin',
            'slugs' => ['amber-ve-sedir', 'siyah-tutun', 'kuru-gul', 'sicak-amber']],
        ['key' => 'yeni-eve', 'icon' => 'home', 'name' => 'Yeni Eve Taşınana', 'title' => 'Yeni Eve Hediye',
            'lead' => 'Her odaya uyan; yeni evi ilk günden sıcacık kokutan seçimler.', 'short' => 'Her odaya uyan',
            'slugs' => ['kesif-seti', 'sicak-amber', 'yesil-incir', 'beyaz-ada-cayi']],
        ['key' => 'is-arkadasina', 'icon' => 'users', 'name' => 'İş Arkadaşına', 'title' => 'İş Arkadaşına Hediye',
            'lead' => 'Masaya sığan, herkesin seveceği; hepsi 1.000 TL’nin altında.', 'short' => 'Masaya sığan',
            'slugs' => ['beyaz-ada-cayi', 'yesil-cay', 'paculi', 'yesil-incir']],
    ];

    /**
     * Budget bands (data.py › GIFT_BUDGETS): label, lowest and highest price
     * in TL, the highest exclusive.
     *
     * @var list<array{0: string, 1: int|null, 2: int|null}>
     */
    public const BUDGETS = [
        ['500 TL Altı', null, 500],
        ['500–1.000 TL', 500, 1000],
        ['1.000 TL ve Üzeri', 1000, null],
    ];

    public function __invoke(Storefront $storefront): View
    {
        $shop = Product::query()
            ->visible()
            ->withCardData()
            ->where('type', '!=', ProductType::GiftCard->value)
            ->get()
            ->reject(fn (Product $product): bool => $product->is_sold_out || $product->price === null)
            ->values();

        $shelves = $this->shelves();

        return view('pages.shop.gift-guide', [
            'season' => $this->season($storefront),
            'shelves' => $shelves,
            'featured' => $shelves->flatMap(fn (array $shelf): Collection => $shelf['products'])->unique('id')->values(),
            'budgets' => $this->budgets($shop),
            'catalogue' => $storefront->categories()->first(),
            'giftCard' => $storefront->giftCard(),
            'discoverySet' => $storefront->discoverySet(),
            'card' => (array) config('shop.gift_card'),
            'wrap' => (array) config('shop.gift_wrap'),
            'label' => (array) config('shop.label'),
            'tiers' => collect((array) config('shop.corporate_tiers')),
        ]);
    }

    /**
     * The shelves with what can be bought on each.
     *
     * @return Collection<int, array{key: string, icon: string, name: string, title: string, lead: string, short: string, products: Collection<int, Product>}>
     */
    private function shelves(): Collection
    {
        $slugs = collect(self::RECIPIENTS)->flatMap(fn (array $recipient): array => $recipient['slugs'])->unique()->values()->all();
        $products = Product::query()
            ->visible()
            ->withCardData()
            ->whereIn('slug->tr', $slugs)
            ->get()
            ->reject(fn (Product $product): bool => $product->is_sold_out)
            ->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr', false));

        return collect(self::RECIPIENTS)
            ->map(fn (array $recipient): array => [
                ...$recipient,
                'products' => collect($recipient['slugs'])->map(fn (string $slug): ?Product => $products->get($slug))->filter()->values(),
            ])
            ->filter(fn (array $shelf): bool => $shelf['products']->isNotEmpty())
            ->values();
    }

    /**
     * Each band's count and lowest price over everything that can be bought,
     * and the address of the list it opens (the category filter's own
     * words for a price range in TL, FilterPath; decision 0144).
     *
     * @param  Collection<int, Product>  $shop
     * @return list<array{label: string, count: int, from: int, query: array{min: int|null, max: int|null}}>
     */
    private function budgets(Collection $shop): array
    {
        return collect(self::BUDGETS)
            ->map(function (array $band) use ($shop): ?array {
                [$label, $low, $high] = $band;
                $inBand = $shop->filter(fn (Product $product): bool => ($low === null || $product->price >= $low * 100) && ($high === null || $product->price < $high * 100));

                return $inBand->isEmpty() ? null : [
                    'label' => $label,
                    'count' => $inBand->count(),
                    'from' => (int) $inBand->min('price'),
                    'query' => ['min' => $low, 'max' => $high !== null ? $high - 1 : null],
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The season in this language: the page's title, the season's name,
     * the forms the copy needs (TR: “Yılbaşından”, “yılbaşından”, “yılbaşı
     * hediyesi”; EN: “New Year”, “New Year gifts”), and its days:
     * delivered before `day` (before the season itself when the panel
     * names no day) when ordered by `last_order` at `cutoff`; personalised
     * labels by `label_last` (default: the label's working days before the
     * last order day). open: the last order day is still ahead, so the
     * page speaks of it; over: the season's own day has passed, so the
     * page no longer names it.
     *
     * @return array{title: string, name: string, from: string, from_lower: string, gift: string, day: CarbonImmutable|null, last_order: CarbonImmutable, cutoff: string, label_last: CarbonImmutable, open: bool, over: bool}
     */
    private function season(Storefront $storefront): array
    {
        $base = $storefront->season();
        $setting = (array) (Setting::get('season') ?? []);
        $name = $base['name'];
        $lastOrder = $base['last_order'];
        $labelLast = filled($setting['label_last'] ?? null)
            ? CarbonImmutable::parse((string) $setting['label_last'])
            : $lastOrder->subWeekdays((int) config('shop.label.days', 2));
        $tr = app()->getLocale() === 'tr';
        $default = $name === Storefront::SEASON['name'];
        $from = match (true) {
            ! $tr => $name,
            $default => 'Yılbaşından',
            default => self::ablative($name),
        };

        return [
            'title' => $storefront->giftGuideTitle(),
            'name' => $name,
            'from' => $from,
            'from_lower' => $tr && $default ? tr_lower($from) : $from,
            'gift' => $tr ? ($default ? 'yılbaşı hediyesi' : $name.' hediyesi') : __(':season hediyesi', ['season' => $name]),
            'day' => $base['day'],
            'last_order' => $lastOrder,
            'cutoff' => (string) ($setting['cutoff'] ?? config('shop.cutoff_hour')),
            'label_last' => $labelLast,
            'open' => $base['open'],
            'over' => $base['over'],
        ];
    }

    /**
     * A special day's name in the ablative: “Sevgililer Günü’nden”, “Kurban
     * Bayramı’ndan”, “Ramazan’dan” (the buffer n after a possessive vowel,
     * as App\View\Storefront › dative).
     */
    private static function ablative(string $name): string
    {
        $suffix = tr_suffix($name, 'ablative');

        if (preg_match('/\s\S*[^aeıioöuü\s][ıiuü]$/u', $name) === 1) {
            return $name.'’nd'.mb_substr($suffix, -2);
        }

        return $name.$suffix;
    }
}
