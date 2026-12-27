<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalog\CategoryListing;
use App\Domain\Catalog\FilterPath;
use App\Domain\Catalog\ScentPage;
use App\Domain\Content\Pages\StockistsPage;
use App\Enums\SortOption;
use App\Http\Controllers\Content\StockistController;
use App\Models\Category;
use App\Models\Product;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Models\Slug;
use App\Models\SlugRedirect;
use App\Support\Localization\Locales;
use App\View\Storefront;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The root namespace (decision 0058): /<slug>/ is a product, a category, a
 * scent page, a scent note or a shop (StockistsPage), /<parent>/<slug>/ a subcategory (/mum/kokulu-mum/). The
 * slugs table says which, in the page's language.
 *
 * - One record, one page per language: an address written with the other
 *   language's slug (/en/hediye-karti/, /gift-card/), a subcategory asked
 *   without its parent or under its parent's other slug, and filter words
 *   of the other language all answer 200 with the page in the language of
 *   the address. The page's canonical address, hreflang, language menu and
 *   Markdown mirror are built from the record (Locales::alternatesFor), so
 *   they name its own address in each language; such an address is in no
 *   sitemap, feed or llms.txt. A slug of the address's own language always
 *   wins over another language's, and a current slug over an old one.
 * - A slug that has changed (slug_redirects) moves for good: the old
 *   address answers 301 to the same address written with the record's
 *   current slug, in the language of the address (decision 0184; the shop
 *   is live, a visitor and a search engine holding the old address are
 *   taken to the new one).
 * - Anything else is 404: an unknown slug, an inactive category or scent,
 *   a product or a scent with a second segment, a subcategory under
 *   another parent.
 * - A product is ProductController@show's (it also answers ?view=quick).
 * - A category is its list (pages_shop.py › collection): filters, order,
 *   "Daha Fazla Göster". Filters are words after it (FilterPath:
 *   /oda-kokusu/ciceksi/en-cok-650-tl/); a filtered address is "noindex,
 *   follow" and keeps the category's canonical address; one that leaves
 *   nothing shows the empty state (collection-empty).
 * - A scent is its page (pages_services.py › scent).
 *
 * facets: the drawer's live counts for a category
 * (GET /kategori/{id}/filtreler.json; js/modules/facets.js).
 */
class SlugController
{
    public function __invoke(Request $request): Response|View
    {
        /* By name: the route's defaults (its cache kind) would fill an absent {child} if taken by position. */
        $slug = (string) $request->route('slug');
        $child = $request->route()?->parameter('child');
        $child = is_string($child) && $child !== '' ? $child : null;
        $rest = $request->route()?->parameter('rest');
        $segments = array_values(array_filter([$child, ...explode('/', is_string($rest) ? $rest : '')]));
        $locale = app()->getLocale();
        $moved = $this->moved($request, $slug, $child, $segments, $locale);

        if ($moved !== null) {
            return redirect()->to($moved, 301);
        }

        /* The second segment is a subcategory when it names one; otherwise it starts the filters. */
        if ($child !== null && $this->namesSubcategory($child, $locale)) {
            return $this->child($request, $slug, $child, array_slice($segments, 1), $locale);
        }

        $model = $this->record($slug, $locale);

        if ($model === null) {
            abort_unless($segments === [] && in_array($slug, StockistsPage::keys(), true), 404);

            return app(StockistController::class)->show($slug);
        }

        abort_if(! $this->isLive($model) || ($segments !== [] && ! $model instanceof Category), 404);

        return $this->show($request, $model, $segments);
    }

    /** The record a word names: a current slug, the page's language first, then another language's. */
    private function record(string $slug, string $locale): ?Model
    {
        return Slug::resolve($slug, $locale);
    }

    /**
     * Where an address written with a changed slug has moved, or null. A
     * word that is no current slug but an old one (slug_redirects) gives
     * way to its record's slug of today in the language of the address;
     * the rest of the address and the query stay as they are. The second
     * segment counts only as a subcategory's old slug (a filter word is no
     * slug). An address that would answer 404 under the new slug too is
     * left to answer 404 here.
     *
     * @param  list<string>  $segments
     */
    private function moved(Request $request, string $slug, ?string $child, array $segments, string $locale): ?string
    {
        $parts = explode('/', trim($request->getPathInfo(), '/'));
        $at = array_search($slug, $parts, true);
        $changed = false;

        if ($at === false) {
            return null;
        }

        $record = $this->old($slug, $locale);

        if ($record !== null && ($segments === [] || $record instanceof Category)) {
            $parts[$at] = $record->slugFor($locale);
            $changed = true;
        }

        if ($child !== null && FilterPath::parse([$child]) === null) {
            $record = $this->old($child, $locale);

            if ($record instanceof Category && $record->parent_id !== null) {
                $parts[$at + 1] = $record->slugFor($locale);
                $changed = true;
            }
        }

        if (! $changed) {
            return null;
        }

        $query = $request->getQueryString();

        return '/'.implode('/', $parts).'/'.($query !== null && $query !== '' ? '?'.$query : '');
    }

    /** The live record a word used to name: an old slug (slug_redirects) that is nobody's slug today. */
    private function old(string $slug, string $locale): ?Model
    {
        if (Slug::resolve($slug, $locale) !== null) {
            return null;
        }

        $record = SlugRedirect::resolve($slug, $locale);

        if ($record === null || ! method_exists($record, 'slugFor') || ! $this->isLive($record)) {
            return null;
        }

        if ($record instanceof Product && ! Product::query()->published()->whereKey($record->getKey())->exists()) {
            return null;
        }

        return $record;
    }

    /** The drawer's live counts: every product's facet values (facets.js counts them). */
    public function facets(Request $request, string $category): JsonResponse
    {
        $model = Category::query()->active()->whereKey((int) $category)->first();

        abort_if($model === null || ($model->parent_id !== null && ! $model->parent?->is_active), 404);

        return response()->json(['items' => (new CategoryListing($model))->items()]);
    }

    /**
     * Whether the second segment is a subcategory. The page's own language
     * decides first: its subcategory slug, then its filter word (a
     * subcategory may not take one, HasRootSlug); only then a subcategory's
     * slug in another language (an old one has moved by then, moved()).
     */
    private function namesSubcategory(string $slug, string $locale): bool
    {
        $own = Slug::query()->for($slug, $locale)->with('sluggable')->first()?->sluggable;

        if ($own !== null) {
            return $own instanceof Category && $own->parent_id !== null;
        }

        if (FilterPath::parse([$slug]) !== null) {
            return false;
        }

        $model = $this->record($slug, $locale);

        return $model instanceof Category && $model->parent_id !== null;
    }

    /** @param  list<string>  $filters */
    private function child(Request $request, string $slug, string $child, array $filters, string $locale): Response|View
    {
        $model = $this->record($child, $locale);

        abort_unless($model instanceof Category && $model->parent !== null && $this->isLive($model), 404);

        $parent = $this->record($slug, $locale);

        abort_unless($parent instanceof Category && $parent->is($model->parent), 404);

        return $this->show($request, $model, $filters);
    }

    /** @param  list<string>  $filters */
    private function show(Request $request, Model $model, array $filters): Response|View
    {
        return match (true) {
            $model instanceof Product => $this->product($request, $model),
            $model instanceof Category => $this->category($request, $model, $filters),
            $model instanceof Scent => $this->scent($model),
            $model instanceof ScentFamily => app()->call([app(ScentFamilyController::class), 'show'], ['family' => $model]),
            $model instanceof ScentNote => app()->call([app(ScentNoteController::class), 'show'], ['request' => $request, 'note' => $model]),
            default => abort(404),
        };
    }

    /** The product page belongs to ProductController (the product pages' owner). */
    private function product(Request $request, Product $product): Response|View
    {
        $controller = __NAMESPACE__.'\\ProductController';

        abort_unless(class_exists($controller), 404);

        return app()->call([app($controller), 'show'], ['request' => $request, 'product' => $product]);
    }

    /**
     * The filters are words in the address (FilterPath) and every address in
     * words answers 200; its canonical is the category. Only the form, which
     * sends a query, is answered with 302 to the address in words.
     *
     * @param  list<string>  $segments
     */
    private function category(Request $request, Category $category, array $segments): View|RedirectResponse
    {
        abort_unless($this->isLive($category), 404);

        $query = array_intersect_key($request->query(), array_flip(FilterPath::QUERY));
        $filters = $this->filters($segments);

        abort_if($filters === null, 404);

        /* A query on top of a filtered address adds to it (the form itself sends to the plain category). */
        $filters = array_replace($filters, $query);

        $listing = new CategoryListing($category, filters: $filters);
        $address = $listing->address();

        if ($query !== []) {
            $others = http_build_query(array_diff_key($request->query(), array_flip(FilterPath::QUERY)));

            return redirect()->to($address.($others !== '' ? '?'.$others : ''), 302);
        }

        abort_if($listing->page() > $listing->lastPage(), 404);

        /* A further page of the whole list is its own canonical address; a filtered or ordered one points at the category. */
        $paged = $listing->page() > 1 && ! $listing->isFiltered() && $listing->sort() === SortOption::Featured;
        $alternates = Locales::alternatesFor($category);

        if ($paged) {
            foreach (array_keys($alternates) as $code) {
                $alternates[$code] = Locales::in($code, fn (): string => FilterPath::url($category, ['page' => $listing->page()]));
            }
        } else {
            /*
             * The language menu opens the same filters in the other language (the words are that
             * language's); this language's own address stays the category: it is the canonical one.
             */
            foreach (array_keys($alternates) as $code) {
                if ($code !== app()->getLocale()) {
                    $alternates[$code] = Locales::in($code, fn (): string => $listing->address());
                }
            }
        }

        Locales::setAlternates($alternates);

        return view('pages.shop.collection', [
            'category' => $category,
            'listing' => $listing,
            'giftCard' => $listing->isEmpty() ? app(Storefront::class)->giftCard() : null,
        ]);
    }

    private function scent(Scent $scent): View
    {
        abort_unless($scent->isListed(), 404);

        $page = new ScentPage($scent);

        Locales::setAlternates(Locales::alternatesFor($scent));

        return view('pages.shop.scent', ['scent' => $scent, 'page' => $page]);
    }

    /**
     * The filter words as the form's parameters, null when one says nothing.
     * Each word is read in the page's language first, then in the other
     * languages: /en/candles/ciceksi/ lists what /en/candles/floral/ lists
     * (the values are the same in every language, FilterPath).
     *
     * @param  list<string>  $segments
     * @return array<string, mixed>|null
     */
    private function filters(array $segments): ?array
    {
        $locale = app()->getLocale();
        $filters = [];

        foreach ($segments as $segment) {
            $read = FilterPath::parse([$segment]);

            foreach (array_diff(Locales::known(), [$locale]) as $other) {
                $read ??= Locales::in($other, fn (): ?array => FilterPath::parse([$segment]));
            }

            if ($read === null) {
                return null;
            }

            foreach ($read as $name => $value) {
                $filters[$name] = is_array($value) && array_is_list($value) ? [...($filters[$name] ?? []), ...$value] : $value;
            }
        }

        return $filters;
    }

    /** An active category under an active parent, an active scent; products decide for themselves. */
    private function isLive(Model $model): bool
    {
        return match (true) {
            $model instanceof Category => $model->is_active && ($model->parent_id === null || (bool) $model->parent?->is_active),
            $model instanceof Scent => $model->isListed(),
            $model instanceof ScentNote => (bool) $model->is_published,
            default => true,
        };
    }
}
