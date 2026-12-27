<?php

namespace App\Domain\Product;

use App\Domain\Content\SafetyNotices;
use App\Enums\ProductType;
use App\Enums\ReviewStatus;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductTypeOption;
use App\Models\Review;
use App\Models\ScentFamily;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Everything a product page shows besides the product itself
 * (pages_shop.py › product, product_set; decisions 0055, 0073, 0129,
 * 0142): the breadcrumb, the meta description, the reviews with their
 * score, the answered questions, what goes with it, the instalments, the
 * same family's scents and what the visitor looked at before.
 */
class ProductPage
{
    /** Tiles in the scent list: more scents than this end with “+N koku”. */
    private const SCENT_TILES = 6;

    /** Reviews on one page; “Daha Fazla Değerlendirme” adds the next ones. */
    public const REVIEWS_PER_PAGE = 10;

    /** Answered questions shown under the reviews. */
    public const QUESTIONS = 5;

    /** Cards in a rail (same family, accessories, recently viewed). */
    public const RAIL = 6;

    /** The longest instalment plan the product page lists; checkout offers the rest. */
    public const INSTALMENTS_UP_TO = 6;

    /** The review sort orders x-reviews offers. */
    private const SORTS = ['newest', 'helpful', 'with_photos', 'rating_desc', 'rating_asc'];

    public function __construct(
        private readonly Pairings $pairings,
        private readonly RecentlyViewed $recentlyViewed,
        private readonly WishlistService $wishlist,
        private readonly CorporatePricing $corporatePricing,
        private readonly ProductSchema $schema,
    ) {}

    /** Loads what every state of the page reads, in one go. */
    public function load(Product $product): Product
    {
        return $product->loadMissing(['variants', 'images', 'category.parent', 'scentFamily', 'notes']);
    }

    /**
     * The view's data for a product page in the given state.
     *
     * @return array<string, mixed>
     */
    public function data(Product $product, ProductState $state, Request $request): array
    {
        $user = $request->user() instanceof User ? $request->user() : null;
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $reviews = $this->reviews($product, $request);

        return [
            'product' => $product,
            'state' => $state,
            'title' => $this->title($product),
            'description' => $this->description($product).match ($state) {
                ProductState::SoldOut => ' '.__('Şu an tükendi.'),
                ProductState::Upcoming => ' '.__('Yakında satışta.'),
                default => '',
            },
            'crumbs' => $this->crumbs($product),
            'schema' => $this->schema->product($product, $state, $reviews['items']),
            'openGraph' => $this->schema->openGraph($product, $state),
            'meters' => $this->meters($product),
            'inWishlist' => $this->wishlist->contains($product, $user),
            'sizes' => $state === ProductState::Available ? CandleSizes::for($product) : [],
            'scents' => $state === ProductState::Available ? $this->scents($product) : [],
            'corporate' => $state === ProductState::Corporate ? $this->corporatePricing->for($product, $user) : null,
            'alternatives' => $state === ProductState::Discontinued ? $this->alternatives($product) : new Collection,
            'reviews' => $reviews,
            'questions' => $this->questions($product),
            'safety' => SafetyProfile::for($product),
            'notices' => SafetyNotices::about($product),
            'installments' => $state->isWaiting() || $state === ProductState::Corporate ? [] : $this->installments($state === ProductState::Subscription ? (int) round((int) $product->price * (100 - (int) config('shop.subscription.discount', 10)) / 100) : (int) $product->price),
            'bundle' => $state === ProductState::Available ? $this->pairings->bundle($product) : null,
            'layering' => $state === ProductState::Available ? $this->pairings->layering($product) : [],
            'accessories' => $state === ProductState::Available && $product->type === ProductType::Candle ? $this->accessories() : new Collection,
            'family' => $this->family($product),
            'setItems' => $state === ProductState::Set ? $this->setItems($product) : new Collection,
            'refills' => $state === ProductState::Subscription ? $this->refills($product) : [],
            'recent' => $this->recentlyViewed->products($user, $sessionId, $product, self::RAIL),
        ];
    }

    /**
     * The scent profile's meters (pages_shop.py › INTENSITY, WARMTH,
     * SPREAD): intensity, warmth and spread, each 1–5, for the ones the
     * product has.
     *
     * @return list<array{label: string, level: int, scale: array{0: string, 1: string}|null, names: array<int, string>|null}>
     */
    public function meters(Product $product): array
    {
        $meters = [];

        if ($product->intensity !== null) {
            $meters[] = ['label' => __('Koku Yoğunluğu'), 'level' => (int) $product->intensity, 'scale' => null, 'names' => null];
        }

        if ($product->warmth !== null) {
            $meters[] = [
                'label' => __('Sıcaklık'),
                'level' => (int) $product->warmth,
                'scale' => [__('Ferah'), __('Sıcak')],
                'names' => [1 => __('Çok ferah'), 2 => __('Ferah'), 3 => __('Dengeli'), 4 => __('Sıcak'), 5 => __('Çok sıcak')],
            ];
        }

        if ($product->spread !== null) {
            $meters[] = [
                'label' => __('Koku Yayılımı'),
                'level' => (int) $product->spread,
                'scale' => [__('Küçük oda'), __('Geniş salon')],
                'names' => [1 => __('10 m²’ye kadar'), 2 => '10–20 m²', 3 => '20–30 m²', 4 => '30–40 m²', 5 => __('40 m² ve üzeri')],
            ];
        }

        return $meters;
    }

    /**
     * Which bottles a refill fits (pages_shop.py › refill_matrix): the
     * same scent's diffuser bottles, a bottle at least as large as the
     * refill takes all of it, a smaller one half; other scents' bottles
     * once washed and dried; never a room spray's.
     *
     * @return list<array{0: string, 1: HtmlString}>
     */
    public function refills(Product $product): array
    {
        if ($product->type !== ProductType::Refill) {
            return [];
        }

        $volume = $this->millilitres((string) $product->defaultVariant()?->name);
        $status = fn (string $text, string $tone): HtmlString => new HtmlString('<span class="status status--'.$tone.'">'.e($text).'</span>');
        $rows = [];

        $diffusers = $product->scent_id === null ? new Collection : Product::query()
            ->visible()
            ->ofType(ProductType::ReedDiffuser)
            ->where('scent_id', $product->scent_id)
            ->with('variants')
            ->orderBy('sort')
            ->get();

        foreach ($diffusers as $diffuser) {
            foreach ($diffuser->variants->sortByDesc(fn ($variant): int => $this->millilitres((string) $variant->name)) as $variant) {
                $bottle = $this->millilitres((string) $variant->name);
                $rows[] = [
                    trim($diffuser->name.' '.$diffuser->kind_label.' '.$variant->name),
                    $volume === 0 || $bottle >= $volume ? $status(__('Uyar'), 'success') : $status(__('Uyar, yarısını kullanın'), 'success'),
                ];
            }
        }

        $rows[] = [__('Diğer Kokuların Difüzör Şişeleri'), $status(__('Şişeyi yıkayıp kurutunca uyar'), 'warning')];
        $rows[] = [__('Oda Spreyi Şişesi'), $status(__('Uymaz'), 'danger')];

        return $rows;
    }

    /** “250 ml” → 250; 0 when the size is not in millilitres. */
    private function millilitres(string $size): int
    {
        return preg_match('/(\d+)\s*ml/i', $size, $match) === 1 ? (int) $match[1] : 0;
    }

    /** The page title: the product's SEO title, else its name. */
    public function title(Product $product): string
    {
        return filled($product->seo_title) ? (string) $product->seo_title : (string) $product->name;
    }

    /**
     * The meta description (pages_shop.py › product): “Amber ve Sedir:
     * Bergamot, amber, sedir. Kokulu Mum, 220 g.”; in English the notes in
     * lower case and the kind in sentence case. A product without notes
     * (a set, an accessory) keeps its own SEO description or summary.
     */
    public function description(Product $product): string
    {
        $notes = trim((string) $product->notes_summary);

        if ($notes === '' || $product->type === ProductType::GiftSet || $product->type === ProductType::Accessory) {
            $own = (string) (filled($product->seo_description) ? $product->seo_description : $product->summary_text);

            return $own !== '' ? $own : $this->plainDescription($product);
        }

        $kind = (string) $product->kind_label;

        if (app()->getLocale() !== 'tr') {
            $notes = in_sentence($notes);
            $kind = mb_strtoupper(mb_substr($kind, 0, 1)).in_sentence(mb_substr($kind, 1));
        }

        $size = $product->size_label;

        return filled($size)
            ? __(':name: :notes. :kind, :size.', ['name' => $product->name, 'notes' => $notes, 'kind' => $kind, 'size' => $size])
            : __(':name: :notes. :kind.', ['name' => $product->name, 'notes' => $notes, 'kind' => $kind]);
    }

    /**
     * A product with nothing written yet still tells the search engine what
     * it is: the start of its description, else its name, kind and size.
     */
    private function plainDescription(Product $product): string
    {
        $paragraph = (string) ($product->description_paragraphs[0] ?? '');

        if ($paragraph !== '') {
            return Str::limit($paragraph, 155, '…', preserveWords: true);
        }

        $facts = implode(', ', array_filter([(string) $product->kind_label, (string) $product->size_label]));

        return implode(' ', array_map(fn (string $part): string => $part.'.', array_filter([(string) $product->name, $facts])));
    }

    /**
     * Ana Sayfa › the top category › the product; a set and the gift card
     * sit under Hediye (the gift guide).
     *
     * @return list<array{0: string, 1: string|null}>
     */
    public function crumbs(Product $product, ?string $last = null): array
    {
        $crumbs = [[__('Ana Sayfa'), route('home')]];

        if (in_array($product->type, [ProductType::GiftSet, ProductType::GiftCard], true)) {
            $crumbs[] = [__('Hediye'), route('gift-guide')];
        } elseif ($product->category instanceof Category) {
            $top = $product->category->parent ?? $product->category;
            $crumbs[] = [(string) $top->name, $top->url];
        }

        $crumbs[] = [$last ?? (string) $product->name, null];

        return $crumbs;
    }

    /**
     * The reviews on this page of the list (newest first unless sorted, a
     * star filter, “Daha Fazla” adding the next page), the counts per star
     * and the aspects the review form asks.
     *
     * @return array{items: Collection<int, Review>, distribution: array<int, int>, aspects: array<string, float>, more: string|null}
     */
    public function reviews(Product $product, Request $request): array
    {
        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'newest';
        $rating = filter_var($request->query('rating'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 5]]);
        $page = filter_var($request->query('review_page'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]) ?: 1;

        $published = fn (): Builder => Review::query()
            ->where('product_id', $product->getKey())
            ->where('status', ReviewStatus::Published)
            ->whereNotNull('published_at');

        $query = $published()->when($rating !== false, fn (Builder $query) => $query->where('rating', $rating));

        match ($sort) {
            'helpful' => $query->orderByDesc('helpful_count'),
            'with_photos' => $query->whereNotNull('photos')->where('photos', '!=', '[]'),
            'rating_desc' => $query->orderByDesc('rating'),
            'rating_asc' => $query->orderBy('rating'),
            default => null,
        };

        $shown = $page * self::REVIEWS_PER_PAGE;
        $items = $query->orderByDesc('published_at')->orderByDesc('id')->limit($shown + 1)->get();
        $hasMore = $items->count() > $shown;
        $items = $items->take($shown)->values();

        $counts = $published()->selectRaw('rating, COUNT(*) as aggregate')->groupBy('rating')->pluck('aggregate', 'rating');
        $distribution = collect(range(5, 1))->mapWithKeys(fn (int $stars): array => [$stars => (int) ($counts[$stars] ?? 0)])->all();

        $scores = $published()
            ->selectRaw('AVG(delivery_rating) as delivery, AVG(packaging_rating) as packaging')
            ->toBase()
            ->first();
        $aspects = array_filter([
            __('Ürün') => (float) $product->rating_avg,
            __('Kargo ve Teslimat') => $scores?->delivery !== null ? round((float) $scores->delivery, 1) : null,
            __('Paketleme') => $scores?->packaging !== null ? round((float) $scores->packaging, 1) : null,
        ], fn (?float $score): bool => $score !== null);

        $more = $hasMore
            ? $product->url.'?'.http_build_query(array_filter([
                'sort' => $sort !== 'newest' ? $sort : null,
                'rating' => $rating !== false ? $rating : null,
                'review_page' => $page + 1,
            ])).'#reviews-title'
            : null;

        return ['items' => $items, 'distribution' => $distribution, 'aspects' => $aspects, 'more' => $more];
    }

    /** @return Collection<int, ProductQuestion> */
    public function questions(Product $product): Collection
    {
        return ProductQuestion::query()
            ->where('product_id', $product->getKey())
            ->where('locale', app()->getLocale())
            ->published()
            ->limit(self::QUESTIONS)
            ->get();
    }

    /**
     * Instalments for x-table (pages_shop.py › installments_block): the
     * single payment, then each plan up to six whose instalment is at least
     * the minimum; 2 and 3 cost the single payment's price.
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function installments(int $price): array
    {
        $minimum = (int) config('payments.min_instalment', 0);

        return collect((array) config('payments.installments'))
            ->filter(fn (string|int|float $rate, int $count): bool => $count <= self::INSTALMENTS_UP_TO)
            ->map(fn (string|int|float $rate, int $count): array => ['count' => $count, 'total' => (int) round($price * (100 + (float) $rate) / 100)])
            ->filter(fn (array $plan): bool => $plan['count'] === 1 || $minimum <= $plan['total'] / $plan['count'])
            ->sortKeys()
            ->map(fn (array $plan): array => [
                $plan['count'] === 1 ? __('Tek Çekim') : __(':count Taksit', ['count' => $plan['count']]),
                money($plan['total'] / $plan['count']),
                money($plan['total']),
            ])
            ->values()
            ->all();
    }

    /**
     * The other scents of the same line (x-variant-links “Koku”): the same
     * kind in the same category, each its own page. Shown when there is a
     * choice; up to six, with more the first five (this one among them) and
     * a last tile with how many are left (more, url: the category).
     *
     * @return list<array<string, mixed>>
     */
    public function scents(Product $product): array
    {
        $siblings = $this->siblings($product)
            ->with(['variants', 'images', 'scentFamily'])
            ->orderBy('sort')
            ->orderBy('id')
            ->limit(self::SCENT_TILES)
            ->get();

        if ($siblings->isEmpty()) {
            return [];
        }

        $more = $siblings->count() === self::SCENT_TILES && $product->category !== null;
        $siblings = $siblings->take($more ? self::SCENT_TILES - 2 : self::SCENT_TILES - 1);

        $line = collect([$product])->merge($siblings);
        $names = $this->scentNames($line, $product);

        $tiles = $line
            ->sortBy(fn (Product $item): array => [(int) $item->sort, (int) $item->getKey()])
            ->map(fn (Product $item): array => [
                'id' => $item->getKey(),
                'name' => $names[$item->getKey()],
                'url' => $item->url,
                'image' => $item->images->first(),
                'shape' => $item->shape,
                'tone' => $item->tone,
                'meta' => $item->scentFamily?->name,
                'sold_out' => $item->is_sold_out,
                'current' => $item->is($product),
            ])
            ->values()
            ->all();

        if ($more) {
            $left = $this->siblings($product)->count() - $siblings->count();
            $tiles[] = ['more' => $left, 'url' => $product->category->url];
        }

        return $tiles;
    }

    /**
     * The scent's name of each product of a line, by id: its name without the
     * closing words that say what it is (“Şakayık Çubuklu Oda Kokusu” →
     * “Şakayık”). Those words come from the type names, the line's category
     * and the card kind, so one product's result never depends on the others.
     * A name that would be left empty, or the same as another's, stays whole.
     *
     * @param  SupportCollection<int, Product>  $line
     * @return array<int, string>
     */
    private function scentNames(SupportCollection $line, Product $product): array
    {
        $kinds = collect(ProductTypeOption::map())->pluck('name')
            ->push($product->category?->getTranslations('name'), $product->category?->parent?->getTranslations('name'))
            ->merge($line->map(fn (Product $item): array => $item->getTranslations('kind_name')))
            ->flatten()
            ->filter()
            ->flatMap(fn (string $name): array => $this->words($name))
            ->mapWithKeys(fn (string $word): array => [$this->foldCase($word) => true]);

        $short = $line->mapWithKeys(function (Product $item) use ($kinds): array {
            $words = $this->words((string) $item->name);
            $count = count($words);

            while ($count > 0 && $kinds->has($this->foldCase($words[$count - 1]))) {
                $count--;
            }

            return [$item->getKey() => $count === 0 ? (string) $item->name : implode(' ', array_slice($words, 0, $count))];
        });

        $repeats = $short->map(fn (string $name): string => $this->foldCase($name))->countBy();

        return $line->mapWithKeys(fn (Product $item): array => [
            $item->getKey() => $repeats[$this->foldCase($short[$item->getKey()])] > 1 ? (string) $item->name : $short[$item->getKey()],
        ])->all();
    }

    /** @return list<string> */
    private function words(string $text): array
    {
        return preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Lower case that keeps the Turkish İ and I apart. */
    private function foldCase(string $text): string
    {
        return mb_strtolower(str_replace(['İ', 'I'], ['i', 'ı'], $text));
    }

    /** The other products of the same line. @return Builder<Product> */
    private function siblings(Product $product): Builder
    {
        return Product::query()
            ->visible()
            ->where('category_id', $product->category_id)
            ->where('type', $product->type)
            ->where('availability', $product->availability)
            ->whereKeyNot($product->getKey())
            ->where(fn (Builder $query) => $product->kind_name === null
                ? $query->whereNull('kind_name')
                : $query->whereNotNull('kind_name'));
    }

    /**
     * The same scent family's products, nothing sold out and never this one
     * (“Aynı Koku Ailesinden”).
     *
     * @return Collection<int, Product>
     */
    public function family(Product $product): Collection
    {
        if ($product->scent_family_id === null) {
            return new Collection;
        }

        return Product::query()
            ->visible()
            ->withCardData()
            ->where('scent_family_id', $product->scent_family_id)
            ->whereKeyNot($product->getKey())
            ->whereNotIn('type', [ProductType::GiftCard, ProductType::Accessory])
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->limit(self::RAIL * 2)
            ->get()
            ->reject(fn (Product $item): bool => $item->is_sold_out)
            ->take(self::RAIL)
            ->values();
    }

    /** @return Collection<int, Product> */
    public function accessories(): Collection
    {
        return Product::query()
            ->visible()
            ->withCardData()
            ->ofType(ProductType::Accessory)
            ->orderBy('sort')
            ->orderBy('id')
            ->limit(self::RAIL)
            ->get();
    }

    /**
     * A product no longer made points to the closest scents still on sale:
     * its own family first, then the families beside it, the same kind
     * before others, the best sellers first.
     *
     * @return Collection<int, Product>
     */
    public function alternatives(Product $product, int $limit = 2): Collection
    {
        $family = $product->scentFamily;
        $neighbours = $family instanceof ScentFamily ? (array) ($family->neighbours ?? []) : [];
        $neighbourIds = $neighbours === [] ? [] : ScentFamily::query()->whereIn('key', $neighbours)->pluck('id')->all();
        $familyIds = array_values(array_filter([$product->scent_family_id, ...$neighbourIds]));

        if ($familyIds === []) {
            return new Collection;
        }

        return Product::query()
            ->visible()
            ->withCardData()
            ->whereIn('scent_family_id', $familyIds)
            ->whereKeyNot($product->getKey())
            ->whereNotIn('type', [ProductType::GiftCard, ProductType::Accessory, ProductType::GiftSet])
            ->get()
            ->filter(fn (Product $item): bool => $item->is_purchasable)
            ->sortBy([
                fn (Product $a, Product $b): int => ((int) $b->scent_family_id === (int) $product->scent_family_id) <=> ((int) $a->scent_family_id === (int) $product->scent_family_id),
                fn (Product $a, Product $b): int => ($b->type === $product->type) <=> ($a->type === $product->type),
                fn (Product $a, Product $b): int => $b->sales_90d <=> $a->sales_90d,
            ])
            ->take($limit)
            ->values();
    }

    /**
     * The products in a gift set (details.set_items, Turkish slugs), in the
     * set's order.
     *
     * @return Collection<int, Product>
     */
    public function setItems(Product $product): Collection
    {
        $slugs = array_values(array_filter((array) $product->detail('set_items', []), 'is_string'));

        if ($slugs === []) {
            return new Collection;
        }

        $found = Product::query()
            ->published()
            ->withCardData()
            ->where(fn (Builder $query) => collect($slugs)->each(fn (string $slug) => $query->orWhere('slug->tr', $slug)))
            ->get()
            ->keyBy(fn (Product $item): string => (string) $item->translate('slug', 'tr'));

        return new Collection(collect($slugs)->map(fn (string $slug): ?Product => $found->get($slug))->filter()->values()->all());
    }
}
