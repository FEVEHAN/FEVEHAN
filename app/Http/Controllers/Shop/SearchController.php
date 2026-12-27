<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalog\ProductSearch;
use App\Domain\Catalog\SearchIndex;
use App\Domain\Catalog\SearchLogger;
use App\Domain\Catalog\SearchResults;
use App\Domain\Catalog\SearchText;
use App\Enums\SortOption;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * Search (decisions 0127, 0128, 0130; pages_shop.py › search_page,
 * search_results, search_empty).
 *
 * show: /arama/ without a query is the live search page (the field
 * answers as the shopper types, from the index; beside it recent searches,
 * this week's most searched, shortcuts). With ?q= it is the results page
 * (products and scent notes as tabs, ?type=notes; order ?sort=, "En
 * Uygun" by default) or, when nothing matches, the no-result page with
 * the closest spelling's results. Private (noindex): every query is a
 * different page. The query joins this session's recent searches (5,
 * newest first), which the page lists for visitors without JavaScript
 * (the browser keeps its own in localStorage).
 *
 * index: the palette's search index (JSON, cached like data).
 *
 * clear: forgets the session's recent searches (the form's no-JavaScript
 * path; search.js clears the browser's own list) and returns to search.
 */
class SearchController
{
    public const RECENT = 'search.recent';

    public const RECENT_MAX = 5;

    private const MAX_LENGTH = 100;

    public function show(Request $request, ProductSearch $search): View
    {
        $query = trim(mb_substr(is_string($q = $request->query('q')) ? $q : '', 0, self::MAX_LENGTH));

        if (SearchText::phrase($query) === '') {
            return view('pages.shop.search', [
                'idle' => $this->idle(),
                'recent' => (array) $request->session()->get(self::RECENT, []),
                'trends' => $this->popular($search),
            ]);
        }

        $this->remember($request, $query);

        $sort = SortOption::tryFrom(is_string($order = $request->query('sort')) ? $order : '');
        $sort = $sort === SortOption::Featured ? null : $sort;
        $page = min(100000, max(1, (int) filter_var($request->query('page', 1), FILTER_VALIDATE_INT, ['options' => ['default' => 1]])));
        $results = new SearchResults($search, $query, $sort, $page);

        if ($page === 1 && $request->query('type') === null) {
            SearchLogger::record($query, $results->products->count() + $results->notes->count());
        }

        if ($results->found()) {
            abort_if($page > $results->lastPage(), 404);

            return view('pages.shop.search-results', [
                'query' => $query,
                'results' => $results,
                'sort' => $sort,
                'tab' => $results->products->isEmpty() || ($request->query('type') === 'notes' && $results->notes->isNotEmpty()) ? 'notes' : 'products',
            ]);
        }

        $guess = $search->suggest($query);
        $guessed = $guess !== null ? new SearchResults($search, $guess) : null;

        return view('pages.shop.search-empty', [
            'query' => $query,
            'guess' => $guessed?->found() ? $guess : null,
            'guessed' => $guessed?->found() ? $guessed : null,
            'row' => $results->emptyRow($guessed?->products ?? collect()),
            'popular' => $this->popular($search),
        ]);
    }

    public function index(SearchIndex $index): JsonResponse
    {
        return response()->json($index->build(), 200, [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function clear(Request $request): RedirectResponse
    {
        $request->session()->forget(self::RECENT);

        return redirect()->route('search', [], 303);
    }

    /** This session's recent searches: the query first, the same words once. */
    private function remember(Request $request, string $query): void
    {
        $key = SearchText::phrase($query);
        $recent = collect((array) $request->session()->get(self::RECENT, []))
            ->filter(fn (mixed $item): bool => is_string($item) && SearchText::phrase($item) !== $key)
            ->prepend($query)
            ->take(self::RECENT_MAX)
            ->values()
            ->all();

        $request->session()->put(self::RECENT, $recent);
    }

    /**
     * Before typing: the best sellers on sale.
     *
     * @return Collection<int, Product>
     */
    private function idle(): Collection
    {
        return Product::query()
            ->visible()
            ->whereNotNull('badge')
            ->withCardData()
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->limit(8)
            ->get()
            ->reject(fn (Product $product): bool => $product->is_sold_out)
            ->take(4)
            ->values();
    }

    /**
     * This week's most searched in the page's language: the week's real
     * searches here, then the panel's list (else
     * config('shop.popular_searches')). The panel writes the list in Turkish
     * and it is translated here (lang/*.json); an entry may also carry its
     * own words per language ({"tr": …, "en": …}). Only what finds something
     * now is offered: a suggestion never leads to the no-result page.
     *
     * @return list<string>
     */
    private function popular(ProductSearch $search): array
    {
        $locale = app()->getLocale();
        $listed = Setting::get('popular_searches');
        $listed = is_array($listed) && $listed !== [] ? $listed : (array) config('shop.popular_searches', []);
        $listed = array_values(array_filter(array_map(fn (mixed $text): string => match (true) {
            is_string($text) && $text !== '' => (string) __($text),
            is_array($text) => (string) ($text[$locale] ?? (is_string($text['tr'] ?? null) ? __($text['tr']) : '')),
            default => '',
        }, $listed), fn (string $text): bool => $text !== ''));

        /* The week's real searches first; the panel's list fills what is missing. */
        $weekly = SearchLogger::weekly(8);
        $known = array_map(fn (string $text): string => SearchText::phrase($text), $weekly);
        $rest = array_filter($listed, fn (string $text): bool => ! in_array(SearchText::phrase($text), $known, true));
        $found = Cache::remember('catalog.search.popular.'.$locale.'.'.md5(json_encode([$weekly, $rest])), 600, fn (): array => array_values(array_filter(
            array_merge($weekly, $rest),
            fn (string $text): bool => $search->products($text)->isNotEmpty() || $search->notes($text)->isNotEmpty(),
        )));

        return array_slice($found, 0, max(8, count($listed)));
    }
}
