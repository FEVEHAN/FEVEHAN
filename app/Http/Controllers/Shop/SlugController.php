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
 * - A slug that has changed (slug_redirects) answers 301 to the record's
 *   address, the query kept; a subcategory asked without its parent, or
 *   under a parent's old slug, too.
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

        /* The second segment is a subcategory when it names one; otherwise it starts the filters. */
        if ($child !== null && $this->namesSubcategory($child, $locale)) {
            return $this->child($request, $slug, $child, array_slice($segments, 1), $locale);
        }

        $model = Slug::resolve($slug, $locale);

        if ($model === null) {
            $moved = SlugRedirect::resolve($slug, $locale);

            if ($moved === null && $segments === [] && in_array($slug, StockistsPage::keys(), true)) {
                return app(StockistController::class)->show($slug);
            }

            abort_if($moved === null || ! $this->isLive($moved) || ($segments !== [] && ! $moved instanceof Category), 404);

            return $this->moved($request, $moved, $segments);
        }

        abort_if($segments !== [] && ! $model instanceof Category, 404);

        if ($model instanceof Category && $model->parent_id !== null) {
            abort_unless($this->isLive($model), 404);

            return $this->moved($request, $model, $segments);
        }

        return $this->show($request, $model, $segments);
    }

    /** The drawer's live counts: every product's facet values (facets.js counts them). */
    public function facets(Request $request, string $category): JsonResponse
    {
        $model = Category::query()->active()->whereKey((int) $category)->first();

        abort_if($model === null || ($model->parent_id !== null && ! $model->parent?->is_active), 404);

        return response()->json(['items' => (new CategoryListing($model))->items()]);
    }

    private function namesSubcategory(string $slug, string $locale): bool
    {
        $model = Slug::resolve($slug, $locale) ?? SlugRedirect::resolve($slug, $locale);

        return $model instanceof Category && $model->parent_id !== null;
    }

    /** @param  list<string>  $filters */
    private function child(Request $request, string $slug, string $child, array $filters, string $locale): Response|View
    {
        $model = Slug::resolve($child, $locale);
        $current = $model !== null;
        $model ??= SlugRedirect::resolve($child, $locale);

        abort_unless($model instanceof Category && $model->parent !== null && $this->isLive($model), 404);

        $parent = Slug::resolve($slug, $locale) ?? SlugRedirect::resolve($slug, $locale);

        abort_unless($parent instanceof Category && $parent->is($model->parent), 404);

        if (! $current || $parent->slugFor($locale) !== $slug) {
            return $this->moved($request, $model, $filters);
        }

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
        $filters = FilterPath::parse($segments);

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

    /** 301 to the record's address, the filters and the query kept. @param  list<string>  $segments */
    private function moved(Request $request, Model $model, array $segments = []): RedirectResponse
    {
        $url = match (true) {
            $model instanceof Product => route('product', $model),
            $model instanceof Category => route('collection', $model),
            $model instanceof Scent => route('scent', $model),
            $model instanceof ScentFamily => route('scent-family', $model),
            $model instanceof ScentNote => route('scent-note', $model),
            default => abort(404),
        };
        $url .= $segments === [] ? '' : implode('/', $segments).'/';
        $query = $request->getQueryString();

        return redirect()->to($url.($query ? '?'.$query : ''), 301);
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
