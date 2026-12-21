<?php

namespace App\Domain\Catalog;

use App\Domain\Content\Pages\DiscoveryProgramPage;
use App\Enums\ProductType;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use App\View\Storefront;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The home page's content (design-system/src/pages_shop.py › home; decisions
 * 0133–0135): the hero slides, the best sellers, the new arrivals and the
 * latest guides.
 *
 * Slides come from the "Vitrin" setting (hero_slides) when the panel has
 * any running today: each slide eyebrow, title, lead (one text or one per
 * language), actions [{label, href, variant, icon}], image and alt (or the
 * mockup's shape, tone, lit), focus, video, poster, starts_at, ends_at.
 * Otherwise the three default slides are drawn from the catalogue: the
 * candles, the discovery set and the refill subscription; a slide whose
 * product is not on sale is left out.
 */
final class HomeShowcase
{
    public const BEST_SELLERS = 8;

    public const NEW_ARRIVALS = 4;

    public const ARTICLES = 3;

    private const VIDEO = 'assets/video/hero-glow.webm';

    private const POSTER = 'assets/video/hero-glow.jpg';

    public function __construct(private readonly Storefront $storefront) {}

    /** @return list<array<string, mixed>> */
    public function slides(): array
    {
        $custom = $this->customSlides();

        return $custom !== [] ? $custom : $this->defaultSlides();
    }

    /**
     * The best sellers of the last 90 days, without sold-out products.
     *
     * @return Collection<int, Product>
     */
    public function bestSellers(): Collection
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->orderByDesc('sales_90d')
            ->orderByDesc('rating_count')
            ->orderBy('id')
            ->limit(self::BEST_SELLERS * 2)
            ->get()
            ->reject(fn (Product $product): bool => $product->is_sold_out)
            ->take(self::BEST_SELLERS)
            ->values();
    }

    /**
     * The newest products on sale.
     *
     * @return Collection<int, Product>
     */
    public function newArrivals(): Collection
    {
        return Product::query()
            ->visible()
            ->where('type', '!=', ProductType::GiftCard)
            ->withCardData()
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->limit(self::NEW_ARRIVALS)
            ->get();
    }

    /**
     * The latest guides.
     *
     * @return Collection<int, BlogPost>
     */
    public function articles(): Collection
    {
        return BlogPost::query()->latestPublished()->with('category')->limit(self::ARTICLES)->get();
    }

    /**
     * The panel's slides running today, in the page's language.
     *
     * @return list<array<string, mixed>>
     */
    private function customSlides(): array
    {
        $slides = Setting::get('hero_slides');

        if (! is_array($slides)) {
            return [];
        }

        $today = CarbonImmutable::now();

        return collect($slides)
            ->filter(fn (mixed $slide): bool => is_array($slide) && filled($this->localized($slide['title'] ?? null)))
            ->filter(fn (array $slide): bool => (blank($slide['starts_at'] ?? null) || CarbonImmutable::parse($slide['starts_at'])->lte($today))
                && (blank($slide['ends_at'] ?? null) || CarbonImmutable::parse($slide['ends_at'])->gte($today)))
            ->map(fn (array $slide): array => [
                'eyebrow' => $this->localized($slide['eyebrow'] ?? null),
                'title' => $this->localized($slide['title']),
                'lead' => $this->localized($slide['lead'] ?? null),
                'actions' => collect((array) ($slide['actions'] ?? []))
                    ->filter(fn (mixed $action): bool => is_array($action) && filled($action['href'] ?? null) && filled($this->localized($action['label'] ?? null)))
                    ->map(fn (array $action): array => [
                        'label' => $this->localized($action['label']),
                        'href' => (string) $action['href'],
                        'variant' => $action['variant'] ?? null,
                        'icon' => $action['icon'] ?? null,
                    ])
                    ->values()
                    ->all(),
                'image' => $slide['image'] ?? null,
                'alt' => $this->localized($slide['alt'] ?? null),
                'shape' => $slide['shape'] ?? 'jar',
                'tone' => $slide['tone'] ?? 'wax',
                'lit' => (bool) ($slide['lit'] ?? false),
                'focus' => $slide['focus'] ?? null,
                'video' => $slide['video'] ?? null,
                'poster' => $slide['poster'] ?? null,
            ])
            ->values()
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function defaultSlides(): array
    {
        $slides = [];
        $candles = $this->candleCategory();
        $video = is_file(public_path(self::VIDEO));

        $slides[] = [
            'eyebrow' => __('Kış Koleksiyonu'),
            'title' => __('Evin Kokusu, Yavaş Yanan Bir Akşam'),
            'lead' => __('Soya ve hindistan cevizi mumu karışımı, pamuk fitil ve 90 saate kadar yanma süresi. Kokular İstanbul’daki atölyemizde küçük partilerle dökülür.'),
            'actions' => array_values(array_filter([
                $candles !== null ? ['label' => __('Mumları Keşfet'), 'href' => FilterPath::url($candles, ['type' => [ProductType::Candle->value]]), 'variant' => 'primary'] : null,
                ['label' => __('Koku Bulucu'), 'href' => route('scent-finder'), 'variant' => $candles !== null ? 'inverse' : 'primary', 'icon' => 'compass'],
            ])),
            'alt' => __('Amber ve Sedir kokulu mum, ahşap masa üzerinde yanarken'),
            'shape' => 'jar',
            'tone' => 'wax',
            'lit' => true,
            'focus' => 'end',
            'video' => $video ? '/'.self::VIDEO : null,
            'poster' => $video && is_file(public_path(self::POSTER)) ? '/'.self::POSTER : null,
        ];

        $set = $this->storefront->discoverySet();

        if ($set !== null) {
            $slides[] = [
                'eyebrow' => __('Yeni · Keşif Seti'),
                'title' => __('Beş Koku, Tek Kutu: Önce Deneyin'),
                'lead' => tagged(
                    __("En sevilen beş kokuyu 30\u{00A0}g’lık mumlarla deneyin. Seti aldıktan sonra <0>e-postanıza</0> :amount indirim kodu gelir.", [
                        'amount' => money(DiscoveryProgramPage::terms()['off'], false),
                    ]),
                    ['<span class="text-nowrap">'],
                ),
                'actions' => [['label' => __('Keşif Setini İncele'), 'href' => $set->url, 'variant' => null]],
                'alt' => __('Keşif seti kutusu, içinde beş küçük mum'),
                'shape' => 'box',
                'tone' => 'clay',
            ];
        }

        $refill = Product::query()->visible()->where('is_subscribable', true)->orderByDesc('sales_90d')->orderBy('id')->first();

        if ($refill !== null) {
            $slides[] = [
                'eyebrow' => __('Abonelik · :percent İndirim', ['percent' => percent((int) config('shop.subscription.discount'))]),
                'title' => __('Difüzörünüz Bitmeden Dolumu Kapınızda'),
                'lead' => __('Dolumu her ay, iki ya da üç ayda bir gönderelim. İstediğiniz zaman atlayın ya da iptal edin.'),
                'actions' => [['label' => __('Aboneliği Keşfet'), 'href' => $refill->url, 'variant' => null]],
                'alt' => __('Amber ve Sedir dolum paketi, difüzör şişesinin yanında'),
                'shape' => 'refill',
                'tone' => 'sage',
            ];
        }

        return $slides;
    }

    /** The top category that sells the candles (/mum/). */
    private function candleCategory(): ?Category
    {
        $candle = Product::query()->visible()->ofType(ProductType::Candle)->whereNotNull('category_id')->with('category.parent')->orderBy('sort')->first();
        $category = $candle?->category;

        return $category?->parent ?? $category;
    }

    /** One text, or one text per language. */
    private function localized(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = $value[app()->getLocale()] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }
}
