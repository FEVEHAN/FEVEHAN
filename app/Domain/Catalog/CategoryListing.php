<?php

namespace App\Domain\Catalog;

use App\Enums\Availability;
use App\Enums\ProductType;
use App\Enums\SortOption;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ScentFamily;
use App\Support\Format;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * A category page's list (design-system/src/pages_shop.py › collection,
 * category_facets; decisions 0126, 0131): the category's products on sale
 * (its subcategories' too), filtered, ordered and shown twelve at a time.
 *
 * The filter form sends in_stock, type[], family[], room[], burn[],
 * occasion[] (UseFacets), price[min] and price[max] (lira) and sort; the
 * address says the same in words (FilterPath). Within a group the
 * choices add up (OR), groups narrow (AND); an option's count leaves its
 * own group out (disjunctive facets), as js/modules/facets.js counts them
 * from items(). An unknown value is ignored, never an error.
 *
 * "Daha Fazla Göster" is a link to …/sayfa-2/ that works without JavaScript:
 * page n shows the first n × 15 products, so the status line ("29 üründen
 * 15 tanesini…") always describes what is on the screen.
 */
final class CategoryListing
{
    public const PER_PAGE = 15;

    public const PRICE_STEP = 50;

    /** The empty state's tiles, in order of preference: type => icon. */
    private const NEARBY_TYPES = [
        'accessory' => 'scissors',
        'incense' => 'leaf',
        'candle' => 'flame',
        'room_spray' => 'drop',
        'reed_diffuser' => 'home',
        'gift_set' => 'gift',
    ];

    /** @var Collection<int, array{id: int, type: string, family: string|null, price: int, in_stock: bool, room: list<string>, burn: list<string>, occasion: list<string>, product: Product}> */
    private Collection $rows;

    /** @var Collection<int, ScentFamily> */
    private Collection $families;

    /** @var list<string> */
    private array $types = [];

    /** @var list<string> */
    private array $familyFilter = [];

    /** @var array<string, list<string>> room, burn, occasion => chosen values */
    private array $uses = ['room' => [], 'burn' => [], 'occasion' => []];

    private bool $inStock = false;

    private ?int $priceMin = null;

    private ?int $priceMax = null;

    private SortOption $sort = SortOption::Featured;

    private int $page = 1;

    /** @var Collection<int, array{id: int, type: string, family: string|null, price: int, in_stock: bool, room: list<string>, burn: list<string>, occasion: list<string>, product: Product}>|null */
    private ?Collection $matching = null;

    /** @var Collection<int, Product>|null */
    private ?Collection $shown = null;

    /** @param  array<string, mixed>|null  $filters  the form's parameters; the request's query when null */
    public function __construct(public readonly Category $category, ?Request $request = null, ?array $filters = null)
    {
        $this->families = ScentFamily::query()->orderBy('sort')->get();
        $familyKeys = $this->families->mapWithKeys(fn (ScentFamily $family): array => [$family->getKey() => $this->familyKey($family)]);

        $this->rows = Product::query()
            ->visible()
            ->inCategory($category)
            ->with('variants')
            ->orderBy('sort')
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product): array => [
                'id' => (int) $product->getKey(),
                'type' => $product->type instanceof ProductType ? $product->type->value : (string) $product->type,
                'family' => $product->scent_family_id !== null ? ($familyKeys[$product->scent_family_id] ?? null) : null,
                'price' => (int) ($product->price ?? 0),
                'in_stock' => self::inStock($product),
                ...UseFacets::of($product),
                'product' => $product,
            ])
            ->values();

        if ($filters !== null || $request !== null) {
            $this->read($filters ?? $request->query());
        }
    }

    /** Ready to ship now: on sale (not a pre-order or coming soon) with a size in stock. */
    public static function inStock(Product $product): bool
    {
        return $product->availability === Availability::Available
            && $product->variants->contains(fn (ProductVariant $variant): bool => ! $variant->is_sold_out);
    }

    /** Products on sale in the category and its subcategories. */
    public function total(): int
    {
        return $this->rows->count();
    }

    /** Products the filters leave. */
    public function count(): int
    {
        return $this->matching()->count();
    }

    public function isFiltered(): bool
    {
        return $this->types !== [] || $this->familyFilter !== [] || array_filter($this->uses) !== [] || $this->inStock || $this->priceNarrowed();
    }

    public function isEmpty(): bool
    {
        return $this->count() === 0;
    }

    /**
     * The page's robots: null for the plain category that has products
     * (Category::isIndexable, told the count this list already holds); a
     * filtered or sorted list is another state of the address and an empty
     * category has nothing to index: "noindex, follow".
     */
    public function robots(): ?string
    {
        $indexable = $this->category->setAttribute('products_count', $this->total())->isIndexable();

        return $indexable && ! $this->isFiltered() && $this->sort === SortOption::Featured ? null : 'noindex, follow';
    }

    public function sort(): SortOption
    {
        return $this->sort;
    }

    public function page(): int
    {
        return $this->page;
    }

    public function lastPage(): int
    {
        return max(1, (int) ceil($this->count() / self::PER_PAGE));
    }

    /**
     * The products on the screen: the first page × 12, in the chosen order,
     * with what a card needs.
     *
     * @return Collection<int, Product>
     */
    public function products(): Collection
    {
        return $this->shown ??= $this->count() === 0 ? collect() : Product::query()
            ->whereKey($this->matching()->pluck('id')->all())
            ->sorted($this->sort)
            ->withCardData()
            ->limit(self::PER_PAGE * $this->page)
            ->get();
    }

    /** "Daha Fazla Göster": a paginator whose last item is the last product shown. */
    public function paginator(): LengthAwarePaginator
    {
        $paginator = new class($this->products()->slice(($this->page - 1) * self::PER_PAGE)->values(), $this->count(), self::PER_PAGE, $this->page) extends LengthAwarePaginator
        {
            /** @var Closure(int): string */
            public Closure $address;

            public function url($page): string
            {
                return ($this->address)(max(1, (int) $page));
            }
        };
        $paginator->address = fn (int $page): string => $this->url(['page' => $page] + $this->state());

        return $paginator;
    }

    /** The highest price on the slider: the dearest product, rounded up to the next hundred (decision 0131). */
    public function priceCeiling(): int
    {
        $highest = (int) ceil(((int) $this->rows->max('price')) / 100);

        return max(100, (int) (ceil($highest / 100) * 100));
    }

    /** The category's lowest price, kuruş (the empty state names it). */
    public function cheapest(): ?int
    {
        $price = $this->rows->min('price');

        return $price !== null ? (int) $price : null;
    }

    public function priceNarrowed(): bool
    {
        return ($this->priceMin !== null && $this->priceMin > 0)
            || ($this->priceMax !== null && $this->priceMax < $this->priceCeiling());
    }

    /**
     * The filter groups for <x-facets>: stock, product type (when the
     * category holds more than one), scent family, price.
     *
     * @return list<array<string, mixed>>
     */
    public function facets(): array
    {
        $facets = [['type' => 'switch', 'name' => 'in_stock', 'label' => __('Yalnızca stoktakiler'), 'checked' => $this->inStock]];

        $types = $this->presentTypes();

        if (count($types) > 1) {
            $facets[] = [
                'type' => 'choice',
                'title' => __('Ürün Türü'),
                'name' => 'type[]',
                'open' => true,
                'selected' => $this->types,
                'options' => array_map(fn (ProductType $type): array => [
                    'value' => $type->value,
                    'label' => $type->label(),
                    'count' => $this->countFor('type', $type->value),
                ], $types),
            ];
        }

        $families = $this->presentFamilies();

        if ($families->isNotEmpty()) {
            $facets[] = [
                'type' => 'choice',
                'title' => __('Koku'),
                'name' => 'family[]',
                'open' => true,
                'selected' => $this->familyFilter,
                'options' => $families->map(fn (ScentFamily $family): array => [
                    'value' => $this->familyKey($family),
                    'label' => $family->name,
                    'count' => $this->countFor('family', $this->familyKey($family)),
                ])->values()->all(),
            ];
        }

        $facets[] = [
            'type' => 'price',
            'title' => __('Fiyat'),
            'low' => $this->priceMin ?? 0,
            'high' => $this->priceMax ?? $this->priceCeiling(),
            'floor' => 0,
            'ceiling' => $this->priceCeiling(),
            'step' => self::PRICE_STEP,
            'open' => true,
        ];

        foreach (UseFacets::groups() as $group => $facet) {
            $present = $this->presentUses($group);

            // One choice everything shares would narrow nothing.
            if ($present === [] || (count($present) === 1 && $this->rows->every(fn (array $row): bool => $row[$group] !== []))) {
                continue;
            }

            $facets[] = [
                'type' => 'choice',
                'title' => $facet['title'],
                'name' => $group.'[]',
                'open' => $this->uses[$group] !== [],
                'selected' => $this->uses[$group],
                'options' => array_map(fn (string $value): array => [
                    'value' => $value,
                    'label' => $facet['options'][$value],
                    'count' => $this->countFor($group, $value),
                ], $present),
            ];
        }

        return $facets;
    }

    /**
     * The family shortcuts under the header (decision 0131): "Tümü" and
     * each family the category holds, most products first, counted from
     * the category's own products.
     *
     * @return list<array{label: string, count: int, href: string, current: bool}>
     */
    public function shortcuts(): array
    {
        $counts = $this->rows->whereNotNull('family')->countBy('family');
        $onlyFamily = count($this->familyFilter) === 1 && $this->types === [] && array_filter($this->uses) === [] && ! $this->inStock && ! $this->priceNarrowed()
            ? $this->familyFilter[0]
            : null;

        $chips = [[
            'label' => __('Tümü'),
            'count' => $this->total(),
            'href' => $this->baseUrl(),
            'current' => ! $this->isFiltered(),
        ]];

        foreach ($this->presentFamilies()->sortByDesc(fn (ScentFamily $family): int => (int) $counts->get($this->familyKey($family), 0)) as $family) {
            $key = $this->familyKey($family);
            $chips[] = [
                'label' => $family->name,
                'count' => (int) $counts->get($key, 0),
                'href' => route('scent-family', $family),
                'current' => $onlyFamily === $key,
            ];
        }

        return $chips;
    }

    /**
     * The applied filters, each with the address without it.
     *
     * @return list<array{label: string, href: string}>
     */
    public function applied(): array
    {
        $current = $this->state();
        $chips = [];

        if ($this->inStock) {
            $chips[] = ['label' => __('Yalnızca stoktakiler'), 'href' => $this->url(['in_stock' => false] + $current)];
        }

        foreach ($this->types as $type) {
            $chips[] = [
                'label' => ProductType::from($type)->label(),
                'href' => $this->url(['type' => array_values(array_diff($this->types, [$type]))] + $current),
            ];
        }

        foreach ($this->familyFilter as $key) {
            $family = $this->families->first(fn (ScentFamily $family): bool => $this->familyKey($family) === $key);
            $chips[] = [
                'label' => (string) $family?->name,
                'href' => $this->url(['family' => array_values(array_diff($this->familyFilter, [$key]))] + $current),
            ];
        }

        foreach (UseFacets::groups() as $group => $facet) {
            foreach ($this->uses[$group] as $value) {
                $chips[] = [
                    'label' => $facet['options'][$value],
                    'href' => $this->url([$group => array_values(array_diff($this->uses[$group], [$value]))] + $current),
                ];
            }
        }

        if ($this->priceNarrowed()) {
            $chips[] = [
                'label' => self::range($this->priceMin ?? 0, $this->priceMax ?? $this->priceCeiling()),
                'href' => $this->url(['min' => null, 'max' => null] + $current),
            ];
        }

        return $chips;
    }

    /** The list without its filters; the order stays. */
    public function clearUrl(): string
    {
        return $this->url(['sort' => $this->sort]);
    }

    /** The category's address. */
    public function baseUrl(): string
    {
        return route('collection', $this->category);
    }

    /**
     * The facet values of every product, for the drawer's live counts
     * (facets.js: {"items": [{"family", "price", "in_stock", "type"}]}).
     *
     * @return list<array<string, mixed>>
     */
    public function items(): array
    {
        return $this->rows->map(fn (array $row): array => array_filter([
            'type' => $row['type'],
            'family' => $row['family'],
            'price' => $row['price'] / 100,
            'in_stock' => $row['in_stock'],
            'room' => $row['room'],
            'burn' => $row['burn'],
            'occasion' => $row['occasion'],
        ], fn (mixed $value): bool => $value !== null && $value !== []))->values()->all();
    }

    /**
     * Every product of the category, in the shop's order (ItemList).
     *
     * @return Collection<int, Product>
     */
    public function all(): Collection
    {
        return $this->rows->pluck('product');
    }

    /**
     * One product of each scent family, in stock (the empty state's "Her
     * Koku Ailesinden Bir Tane").
     *
     * @return Collection<int, Product>
     */
    public function picks(): Collection
    {
        $ids = $this->presentFamilies()
            ->map(fn (ScentFamily $family): ?int => $this->rows->first(fn (array $row): bool => $row['family'] === $this->familyKey($family) && $row['in_stock'])['id'] ?? null)
            ->filter()
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $products = Product::query()->whereKey($ids->all())->withCardData()->get()->keyBy('id');

        return $ids->map(fn (int $id): ?Product => $products->get($id))->filter()->values();
    }

    /**
     * Other parts of the shop within reach (the empty state's "Bütçenize
     * Daha Yakın"): for kinds this category does not sell, how many and from
     * what price, cheapest first; a kind within the price filter says its
     * cheapest product fits. The gift card closes the list.
     *
     * @return list<array{icon: string, title: string, text: string, href: string}>
     */
    public function nearby(?Product $giftCard): array
    {
        $own = $this->rows->pluck('type')->unique()->all();
        $limit = $this->priceMax !== null ? $this->priceMax * 100 : null;
        $types = array_values(array_diff(array_keys(self::NEARBY_TYPES), $own));

        $products = $types === [] ? collect() : Product::query()
            ->visible()
            ->ofType(...$types)
            ->whereNotNull('category_id')
            ->with(['variants', 'category'])
            ->get()
            ->filter(fn (Product $product): bool => self::inStock($product));

        $tiles = $products
            ->groupBy(fn (Product $product): string => $product->type->value)
            ->map(function (Collection $group, string $type) use ($limit): array {
                /** @var Product $cheapest */
                $cheapest = $group->sortBy(fn (Product $product): int => (int) $product->price)->first();
                $text = trans_choice('{1} :count ürün · :price’den.|[0,*] :count ürün · :price’den.', $group->count(), ['count' => number_text($group->count()), 'price' => money((int) $cheapest->price)]);

                if ($limit !== null && (int) $cheapest->price <= $limit) {
                    $text .= ' '.__(':name bütçenize uyar.', ['name' => $cheapest->name]);
                }

                return [
                    'icon' => self::NEARBY_TYPES[$type],
                    'title' => $type === ProductType::Accessory->value ? __('Mum Aksesuarları') : ProductType::from($type)->label(),
                    'text' => $text,
                    'href' => FilterPath::url($cheapest->category, ['type' => [$type], 'sort' => SortOption::PriceAsc]),
                    'price' => (int) $cheapest->price,
                ];
            })
            ->sortBy('price')
            ->take(3)
            ->map(fn (array $tile): array => array_diff_key($tile, ['price' => true]))
            ->values()
            ->all();

        if ($giftCard !== null && $giftCard->price_from !== null) {
            $tiles[] = [
                'icon' => 'gift',
                'title' => __('Hediye Kartı'),
                'text' => __(':price’den; tüm ürünlerde geçerli.', ['price' => money((int) $giftCard->price_from)]),
                'href' => $giftCard->url,
            ];
        }

        return $tiles;
    }

    /** Why nothing is shown, and the way forward (decision 0126). */
    public function emptyReason(): string
    {
        $name = in_sentence((string) $this->category->name);

        if ($this->total() === 0) {
            return __('Bu bölümde şu an satışta ürün yok; mağazanın öteki bölümlerine göz atın ya da bir dakikada size uyan kokuyu birlikte bulalım.');
        }

        if ($this->priceNarrowed() && $this->cheapest() !== null) {
            return __('Seçtiğiniz fiyat aralığında :name yok; en uygun fiyatlısı :price. Filtreyi kaldırın ya da bir dakikada size uyan kokuyu birlikte bulalım.', [
                'name' => $name,
                'price' => money($this->cheapest()),
            ]);
        }

        return __('Seçtiğiniz filtrelere uyan :name yok. Filtreleri kaldırın ya da bir dakikada size uyan kokuyu birlikte bulalım.', ['name' => $name]);
    }

    /** "0–100 TL", "TRY 0–100": a price range as the filter's summary writes it. */
    public static function range(int $low, int $high): string
    {
        return Format::moneyRange($low, $high);
    }

    /** The category's address with these filters. @param  array<string, mixed>  $state */
    public function url(array $state): string
    {
        return FilterPath::url($this->category, $state);
    }

    /** The one address of what is on the screen: filters, order and page. */
    public function address(): string
    {
        return $this->url(['page' => $this->page] + $this->state());
    }

    /** Reads the filters, keeping only the values this category can match. @param  array<string, mixed>  $query */
    private function read(array $query): void
    {
        $presentTypes = array_map(fn (ProductType $type): string => $type->value, $this->presentTypes());
        $presentFamilies = $this->presentFamilies()->map(fn (ScentFamily $family): string => $this->familyKey($family))->all();

        $this->types = array_values(array_intersect($presentTypes, $this->strings($query['type'] ?? null)));
        $this->familyFilter = array_values(array_intersect($presentFamilies, $this->strings($query['family'] ?? null)));
        $this->inStock = filter_var($query['in_stock'] ?? false, FILTER_VALIDATE_BOOLEAN);

        foreach (array_keys($this->uses) as $group) {
            $this->uses[$group] = array_values(array_intersect($this->presentUses($group), $this->strings($query[$group] ?? null)));
        }

        $price = $query['price'] ?? null;
        $price = is_array($price) ? $price : [];
        $min = $this->lira($price['min'] ?? null);
        $max = $this->lira($price['max'] ?? null);

        if ($min !== null && $max !== null && $min > $max) {
            [$min, $max] = [$max, $min];
        }

        $this->priceMin = $min;
        $this->priceMax = $max;
        $this->sort = SortOption::tryFrom(is_string($query['sort'] ?? null) ? $query['sort'] : '') ?? SortOption::Featured;
        $this->page = max(1, (int) filter_var($query['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['default' => 1]]));
    }

    /**
     * @return array{in_stock: bool, type: list<string>, family: list<string>, room: list<string>, burn: list<string>, occasion: list<string>, min: int|null, max: int|null, sort: SortOption}
     */
    private function state(): array
    {
        return [
            'in_stock' => $this->inStock,
            'type' => $this->types,
            'family' => $this->familyFilter,
            ...$this->uses,
            'min' => $this->priceMin > 0 ? $this->priceMin : null,
            'max' => $this->priceMax !== null && $this->priceMax < $this->priceCeiling() ? $this->priceMax : null,
            'sort' => $this->sort,
        ];
    }

    /** @return Collection<int, array{id: int, type: string, family: string|null, price: int, in_stock: bool, room: list<string>, burn: list<string>, occasion: list<string>, product: Product}> */
    private function matching(): Collection
    {
        return $this->matching ??= $this->rows->filter(fn (array $row): bool => $this->matches($row))->values();
    }

    /** @param  array{id: int, type: string, family: string|null, price: int, in_stock: bool, room: list<string>, burn: list<string>, occasion: list<string>}  $row */
    private function matches(array $row, ?string $skip = null): bool
    {
        if ($this->inStock && ! $row['in_stock']) {
            return false;
        }

        if ($this->priceMin !== null && $row['price'] < $this->priceMin * 100) {
            return false;
        }

        if ($this->priceMax !== null && $row['price'] > $this->priceMax * 100) {
            return false;
        }

        if ($skip !== 'type' && $this->types !== [] && ! in_array($row['type'], $this->types, true)) {
            return false;
        }

        foreach ($this->uses as $group => $chosen) {
            if ($skip !== $group && $chosen !== [] && array_intersect($chosen, $row[$group]) === []) {
                return false;
            }
        }

        return $skip === 'family' || $this->familyFilter === [] || in_array($row['family'], $this->familyFilter, true);
    }

    /** How many products an option would leave, its own group left out. */
    private function countFor(string $group, string $value): int
    {
        return $this->rows->filter(fn (array $row): bool => in_array($value, (array) $row[$group], true) && $this->matches($row, $group))->count();
    }

    /** The choices of a group the category's products have, in the group's order. @return list<string> */
    private function presentUses(string $group): array
    {
        $present = $this->rows->pluck($group)->flatten()->unique()->all();

        return array_values(array_intersect(array_map('strval', array_keys(UseFacets::groups()[$group]['options'])), $present));
    }

    /** @return list<ProductType> */
    private function presentTypes(): array
    {
        $present = $this->rows->pluck('type')->unique()->all();

        return array_values(array_filter(ProductType::cases(), fn (ProductType $type): bool => in_array($type->value, $present, true)));
    }

    /** @return Collection<int, ScentFamily> */
    private function presentFamilies(): Collection
    {
        $present = $this->rows->pluck('family')->filter()->unique()->all();

        return $this->families->filter(fn (ScentFamily $family): bool => in_array($this->familyKey($family), $present, true))->values();
    }

    private function familyKey(ScentFamily $family): string
    {
        $key = $family->key;

        return $key instanceof \BackedEnum ? (string) $key->value : (string) $key;
    }

    /** @return list<string> */
    private function strings(mixed $value): array
    {
        return array_values(array_filter(array_map(
            fn (mixed $item): string => is_scalar($item) ? (string) $item : '',
            is_array($value) ? $value : ($value === null ? [] : [$value]),
        ), fn (string $item): bool => $item !== ''));
    }

    private function lira(mixed $value): ?int
    {
        if (! is_scalar($value) || trim((string) $value) === '' || ! is_numeric($value)) {
            return null;
        }

        return max(0, (int) round((float) $value));
    }
}
