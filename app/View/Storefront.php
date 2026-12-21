<?php

namespace App\View;

use App\Domain\Cart\CartService;
use App\Domain\Catalog\FilterPath;
use App\Domain\Content\SupportHours;
use App\Domain\Product\WishlistService;
use App\Enums\SortOption;
use App\Models\Category;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\Setting;
use App\Models\User;
use App\Support\Localization\Locales;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * The shared data of the storefront shell (docs/20-architecture/15-laravel-build.md
 * § 7): the categories and the mega menu's best sellers, the cart and
 * wishlist counts, the signed-in customer, the season and the announcement.
 *
 * One instance per request (scoped): the shell's parts (top bar, mega menu,
 * side rail, tab bar, footer, menu drawer) all read it through
 * StorefrontComposer, and every value is read once. Page views never query
 * these themselves.
 */
final class Storefront
{
    /**
     * The season when no setting names one (design-system/src/data.py ›
     * SEASON): the gift guide, the announcement and the menu drawer follow
     * it. last_order is a month-day of the current year or a full date;
     * goal is the name as the “in time for” sentence needs it, in Turkish
     * the dative (“Yılbaşına yetişmesi için”).
     *
     * @var array{name: string, last_order: string, goal: string}
     */
    public const SEASON = ['name' => 'Yılbaşı', 'last_order' => '12-22', 'goal' => 'Yılbaşına'];

    /**
     * Navigation keys of the top categories (shell.py › _top_bar): the
     * layout's `current` path names them ("explore/candles"), keyed by the
     * category's Turkish slug.
     *
     * @var array<string, string>
     */
    public const NAV_KEYS = ['oda-kokusu' => 'room', 'mum' => 'candles', 'tutsu' => 'incense'];

    /** Products per category in the mega menu's showcase (component API › Mega Menu › featured). */
    public const FEATURED = 4;

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * The top-level categories in menu order.
     *
     * @return Collection<int, Category>
     */
    public function categories(): Collection
    {
        return $this->tree()['top'];
    }

    /** Products on sale in a top category and its subcategories (/mum/ and /mum/kokulu-mum/). */
    public function productCount(Category $category): int
    {
        $counts = $this->remember('product-counts', fn (): Collection => Product::query()
            ->visible()
            ->selectRaw('category_id, count(*) as aggregate')
            ->groupBy('category_id')
            ->pluck('aggregate', 'category_id'));

        return (int) collect($this->categoryIds($category))->sum(fn (int|string $id): int => (int) ($counts[$id] ?? 0));
    }

    /**
     * A category's best sellers for the mega menu's showcase: the four
     * most sold in the last 90 days, without discontinued products.
     *
     * @return Collection<int, Product>
     */
    public function bestSellers(Category $category, int $limit = self::FEATURED): Collection
    {
        return $this->remember('best-sellers.'.$category->getKey().'.'.$limit, fn (): Collection => Product::query()
            ->visible()
            ->whereIn('category_id', $this->categoryIds($category))
            ->orderByDesc('sales_90d')
            ->limit($limit)
            ->with(['variants', 'images'])
            ->get());
    }

    /** The first picture of a product, or null: x-media then draws the mockup (shape, tone). */
    public static function cover(Product $product): ?Model
    {
        return $product->images->sortBy('sort')->first();
    }

    /**
     * The scent families in their order (mega menu columns, 404 tiles).
     *
     * @return Collection<int, ScentFamily>
     */
    public function families(): Collection
    {
        return $this->remember('families', fn (): Collection => ScentFamily::query()
            ->withCount(['products' => fn ($products) => $products->visible()])
            ->orderBy('sort')
            ->get());
    }

    /**
     * aria-current of a navigation key (shell.py › _current): `current` is a
     * path of keys ("explore/finder"); the last one is this page ("page"),
     * the ones before it the section it sits in ("true").
     */
    public static function ariaCurrent(string $key, ?string $current): ?string
    {
        $parts = explode('/', (string) $current);

        if (! in_array($key, $parts, true)) {
            return null;
        }

        return $key === end($parts) ? 'page' : 'true';
    }

    /**
     * The side rail's and the tab bar's items (shell.py › NAV_ITEMS, without
     * search: the top bar has it). Keşfet opens the menu drawer (decision
     * 0133); without JavaScript it goes to the home page's categories.
     *
     * @return list<array{key: string, label: string, icon: string, href: string}>
     */
    public function navItems(): array
    {
        return [
            ['key' => 'home', 'label' => __('Ana Sayfa'), 'icon' => 'home', 'href' => route('home')],
            ['key' => 'explore', 'label' => __('Keşfet'), 'icon' => 'compass', 'href' => route('home').'#kategoriler'],
            ['key' => 'wishlist', 'label' => __('Favoriler'), 'icon' => 'heart', 'href' => route('wishlist')],
            ['key' => 'cart', 'label' => __('Sepet'), 'icon' => 'bag', 'href' => route('cart')],
            ['key' => 'account', 'label' => __('Hesap'), 'icon' => 'user', 'href' => route('account')],
        ];
    }

    /** The Turkish slug of a category: stable ids (mega-oda-kokusu) in both languages. */
    public function categoryKey(Model $category): string
    {
        return (string) (method_exists($category, 'isTranslatableAttribute') && $category->isTranslatableAttribute('slug')
            ? $category->translate('slug', 'tr')
            : $category->getAttribute('slug'));
    }

    /** The navigation key of a top category: room, candles, incense (or its slug). */
    public function navKey(Model $category): string
    {
        $slug = $this->categoryKey($category);

        return self::NAV_KEYS[$slug] ?? $slug;
    }

    /**
     * The mega menu's model (admin › Ayarlar › Menü, decision 0064): the
     * setting `mega` over config('shop.mega'). layout: products (category
     * list and each one's best sellers), columns or visual; counts: product
     * count beside each category; promo: the gift guide card.
     *
     * @return array{layout: string, counts: bool, promo: bool}
     */
    public function mega(): array
    {
        return $this->remember('mega', function (): array {
            $setting = $this->setting('mega');
            $mega = array_merge(['layout' => 'products', 'counts' => true, 'promo' => true], (array) config('shop.mega'), is_array($setting) ? $setting : []);

            return [
                'layout' => in_array($mega['layout'], ['products', 'columns', 'visual'], true) ? $mega['layout'] : 'products',
                'counts' => (bool) $mega['counts'],
                'promo' => (bool) $mega['promo'],
            ];
        });
    }

    /** A scent family's own page (/odunsu/). */
    public function familyUrl(Model $family): string
    {
        return route('scent-family', $family);
    }

    /**
     * A product listing sorted one way (“Yeni Gelenler”, “Çok Satanlar”):
     * the first category with ?sort=newest or ?sort=best_selling. There is
     * no all-products page (decision 0133).
     */
    public function listingUrl(string $sort): string
    {
        $category = $this->categories()->first();

        return $category ? FilterPath::url($category, ['sort' => SortOption::tryFrom((string) $sort)]) : route('home');
    }

    /** The gift card product (“Hediye Kartı” in the menu and the footer). */
    public function giftCard(): ?Product
    {
        return $this->remember('gift-card', fn (): ?Product => $this->publishedOfType('gift_card'));
    }

    /** The discovery set (“Keşif Seti” in the mega menu): the best-selling gift set. */
    public function discoverySet(): ?Product
    {
        return $this->remember('discovery-set', fn (): ?Product => $this->publishedOfType('gift_set'));
    }

    /** Lines in the cart (top bar, side rail, tab bar); 0 while the cart service is missing. */
    public function cartCount(): int
    {
        return $this->remember('cart-count', fn (): int => class_exists(CartService::class)
            ? (int) app(CartService::class)->count()
            : 0);
    }

    /** Products on the signed-in customer's wishlist; 0 for a guest. */
    public function wishlistCount(): int
    {
        return $this->remember('wishlist-count', function (): int {
            /* Guests keep their list in the session, members in the database (WishlistService). */
            return app(WishlistService::class)->count($this->user());
        });
    }

    public function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /** Whether the visitor has anything to choose: more than one language or more than one currency is on. */
    public function hasLocaleChoice(): bool
    {
        return count(Locales::all()) > 1 || count((array) config('shop.currencies')) > 1;
    }

    /** The approximate-price currency the visitor chose (decision 0065); payment is always TRY. */
    public function currency(): string
    {
        $currency = (string) session('currency', config('shop.currency'));

        return array_key_exists($currency, (array) config('shop.currencies')) ? $currency : (string) config('shop.currency');
    }

    /** The colour of the announcement line: <html data-season> (css/tokens/semantic.css › season themes). */
    public function seasonTheme(): ?string
    {
        return $this->remember('season.theme', function (): ?string {
            $theme = data_get($this->setting('season'), 'theme');

            return in_array($theme, ['newyear', 'love'], true) ? $theme : null;
        });
    }

    /**
     * The season: its name in the page's language, the last order day
     * (“Yılbaşı”, 22 Aralık) and the goal, the name as “in time for”
     * needs it: :season yetişmesi için son sipariş → “Yılbaşına”, in
     * English the name (“New Year”). Setting `season`, else
     * config('shop.season'), else Yılbaşı. A season given without a goal
     * takes the dative of its name in Turkish (“Anneler Günü’ne”).
     *
     * @return array{name: string, last_order: CarbonImmutable, goal: string}
     */
    public function season(): array
    {
        return $this->remember('season.'.app()->getLocale(), function (): array {
            $season = $this->setting('season');
            $season = is_array($season) ? $season : (array) config('shop.season', self::SEASON);
            $season += ['name' => self::SEASON['name'], 'last_order' => self::SEASON['last_order']];
            $name = $this->localized($season['name']);

            return [
                'name' => $name,
                'last_order' => $this->day((string) $season['last_order']),
                'goal' => $this->goal($season, $name),
            ];
        });
    }

    /**
     * The season's name for “:season yetişmesi için”: the setting's goal
     * (one text or one per language), else in Turkish the default
     * season's “Yılbaşına” or the dative of the name, in English the name.
     *
     * @param  array<string, mixed>  $season
     */
    private function goal(array $season, string $name): string
    {
        if (filled($season['goal'] ?? null)) {
            $goal = $season['goal'];

            return is_array($goal) ? (string) ($goal[app()->getLocale()] ?? $name) : (app()->getLocale() === 'tr' ? (string) $goal : $name);
        }

        if (app()->getLocale() !== 'tr') {
            return $name;
        }

        return $season['name'] === self::SEASON['name'] ? self::SEASON['goal'] : self::dative($name);
    }

    /**
     * A special day's name in the dative: “Sevgililer Günü’ne”, “Kurban
     * Bayramı’na”, “Ramazan’a”. A name of two words whose last word ends
     * in the possessive vowel takes the buffer n (Günü’ne, not Günü’ye).
     */
    private static function dative(string $name): string
    {
        $suffix = tr_suffix($name, 'dative');

        if (preg_match('/\s\S*[^aeıioöuü\s][ıiuü]$/u', $name) === 1) {
            return $name.'’n'.mb_substr($suffix, -1);
        }

        return $name.$suffix;
    }

    /** “Yılbaşı · Son sipariş 22 Aralık” (menu drawer promo). */
    public function seasonLine(): string
    {
        $season = $this->season();

        return __(':season · Son sipariş :date', ['season' => $season['name'], 'date' => date_text($season['last_order'], 'day')]);
    }

    /**
     * The announcement line: the setting `announcement` when it is a text
     * (or one text per language), nothing when it is false, otherwise free
     * shipping and the season's last order day linking to the gift guide.
     */
    public function announcement(): ?HtmlString
    {
        return $this->remember('announcement.'.app()->getLocale(), function (): ?HtmlString {
            $setting = $this->setting('announcement');

            if ($setting === false || $setting === '') {
                return null;
            }

            if (is_string($setting) || is_array($setting)) {
                return new HtmlString(e($this->localized($setting)));
            }

            $season = $this->season();

            return tagged(__(':amount üzeri ücretsiz kargo · <0>:season için son sipariş: :date</0>', [
                'amount' => money((int) config('shop.free_shipping'), false),
                'season' => $season['name'],
                'date' => date_text($season['last_order'], 'day'),
            ]), ['<a href="'.e(route('gift-guide')).'">']);
        });
    }

    /**
     * The phone number as written on the page: its digit groups never break
     * (no-break spaces, 65-turkish-writing D).
     */
    public function phone(): string
    {
        return str_replace(' ', "\u{00A0}", (string) config('shop.company.phone'));
    }

    /**
     * The support hours in the page's language: “09:00–18:00” in Turkish,
     * “09:00–18:00” in English (config('shop.company.hours')).
     */
    public function hours(): string
    {
        return SupportHours::team()->text();
    }

    /**
     * A way to reach the shop for <x-shell.contact-channels> (contact page,
     * error and system pages): whatsapp, phone, mail, live, assistant or
     * instagram, with its usual line under it unless one is given.
     *
     * @return array{icon: string, label: string, href: string, text: string, meta: string}
     */
    public function channel(string $key, ?string $meta = null): array
    {
        $hours = SupportHours::team()->weekdays();
        $instagram = (string) config('shop.social.Instagram');

        $channel = match ($key) {
            'whatsapp' => ['whatsapp', __('WhatsApp'), (string) config('shop.company.whatsapp'), __('Mesaj Gönder'), __(':hours, genellikle 1 saat içinde', ['hours' => $hours])],
            'phone' => ['phone', __('Telefon'), $this->phoneHref(), $this->phone(), $hours],
            'mail' => ['mail', __('E-posta'), 'mailto:'.config('shop.company.email'), (string) config('shop.company.email'), __('1 iş günü içinde yanıt')],
            'live' => ['headset', __('Canlı Destek'), route('assistant').'#temsilci', __('Temsilciye Bağlan'), SupportHours::live()->weekdays()],
            'assistant' => ['sparkle', __('Alışveriş Asistanı (YZ)'), route('assistant'), __('Soru Sor'), __('Her saat, anında; koku seçimi ve kullanım')],
            'instagram' => ['instagram', 'Instagram', $instagram, '@'.basename((string) parse_url($instagram, PHP_URL_PATH)), __('Mesajlara gün içinde yanıt')],
        };

        return [
            'icon' => $channel[0],
            'label' => $channel[1],
            'href' => $channel[2],
            'text' => $channel[3],
            'meta' => $meta ?? $channel[4],
        ];
    }

    /** The tel: link of the shop's phone. */
    public function phoneHref(): string
    {
        return 'tel:'.config('shop.company.phone_e164');
    }

    /**
     * The active categories once: the top level and each one's children.
     *
     * @return array{top: Collection<int, Category>, children: Collection<int|string, Collection<int, Category>>}
     */
    private function tree(): array
    {
        return $this->remember('categories', function (): array {
            $categories = Category::query()
                ->where('is_active', true)
                ->orderBy('sort')
                ->get();

            return [
                'top' => $categories->whereNull('parent_id')->values(),
                'children' => $categories->whereNotNull('parent_id')->groupBy('parent_id'),
            ];
        });
    }

    /** @return list<int|string> */
    private function categoryIds(Category $category): array
    {
        $children = $this->tree()['children']->get($category->getKey(), collect());

        return [$category->getKey(), ...$children->map(fn (Category $child): int|string => $child->getKey())->all()];
    }

    private function publishedOfType(string $type): ?Product
    {
        return Product::query()
            ->published()
            ->ofType($type)
            ->orderByDesc('sales_90d')
            ->first();
    }

    /** A setting's value (admin › Ayarlar; cached until it is saved), null when there is none. */
    private function setting(string $key): mixed
    {
        return $this->remember('setting.'.$key, fn (): mixed => Setting::get($key));
    }

    /** A setting text in the page's language: one string (translated) or {"tr": …, "en": …}. */
    private function localized(mixed $value): string
    {
        if (is_array($value)) {
            return (string) ($value[app()->getLocale()] ?? $value['tr'] ?? reset($value));
        }

        return __((string) $value);
    }

    /** "12-22" (this year's 22 December) or a full date. */
    private function day(string $value): CarbonImmutable
    {
        if (preg_match('/^\d{2}-\d{2}$/', $value)) {
            return CarbonImmutable::parse(now()->year.'-'.$value);
        }

        return CarbonImmutable::parse($value);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function remember(string $key, Closure $callback): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $callback();
        }

        return $this->memo[$key];
    }
}
