<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Product\ReviewVotes;
use App\Http\Requests\Shop\ReviewPageVoteRequest;
use App\Models\Category;
use App\Models\Review;
use App\View\Storefront;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

/**
 * All customer reviews (/yorumlar/; pages_promo.py › reviews; decision
 * 0096): the shop's score in a sticky column (average, the distribution as
 * filters, the aspects the review form asks), customer photos, then every
 * published review, each led by its product, and why they can be trusted.
 *
 * Query: ?category=room|candles|incense or ?photos=1 (the chips),
 * ?rating=1…5 (the distribution), ?sort=newest|helpful|rating_desc|
 * rating_asc, ?page=2 (“Daha Fazla Değerlendirme”). Any of them is another
 * state of the address: noindex, follow (40-urls-and-i18n.md).
 *
 * helpful: “Faydalı mı?” posts to this page's address (helpful=rv-12 or
 * unhelpful=rv-12); one answer per visitor (App\Domain\Product\ReviewVotes).
 */
class ReviewController
{
    /** @var list<string> */
    public const SORTS = ['newest', 'helpful', 'rating_desc', 'rating_asc'];

    public const PER_PAGE = 10;

    /** Customer photos above the list. */
    public const PHOTOS = 4;

    public function __invoke(Request $request, Storefront $storefront): View
    {
        $categories = $storefront->categories();
        $category = $categories->first(fn (Category $category): bool => $storefront->navKey($category) === $request->query('category'));
        $withPhotos = $request->query('photos') === '1';
        $rating = in_array((int) $request->query('rating'), [1, 2, 3, 4, 5], true) ? (int) $request->query('rating') : null;
        $sort = in_array($request->query('sort'), self::SORTS, true) ? (string) $request->query('sort') : 'newest';

        $reviews = $this->published()
            ->with(['product' => fn ($query) => $query->withCardData(), 'variant'])
            ->when($category, fn (Builder $query) => $query->whereHas('product', fn (Builder $product) => $product->inCategory($category)))
            ->when($withPhotos, fn (Builder $query) => $query->whereNotNull('photos')->where('photos', '!=', '[]'))
            ->when($rating, fn (Builder $query) => $query->where('rating', $rating))
            ->tap(fn (Builder $query) => $this->order($query, $sort))
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('pages.shop.reviews', [
            'reviews' => $reviews,
            'summary' => $this->summary(),
            'photos' => $this->photos(),
            'categories' => $categories,
            'category' => $category,
            'withPhotos' => $withPhotos,
            'rating' => $rating,
            'sort' => $sort,
            'storefront' => $storefront,
            'robots' => $request->hasAny(['category', 'photos', 'rating', 'sort', 'page']) ? 'noindex, follow' : null,
        ]);
    }

    public function helpful(ReviewPageVoteRequest $request, ReviewVotes $votes): JsonResponse|RedirectResponse
    {
        $review = $this->published()->whereKey($request->reviewId())->firstOrFail();

        $votes->vote($review, $request->isHelpful(), $request->user(), $request->session()->getId(), $request->ip());
        $review->refresh();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => __('Teşekkürler, geri bildiriminiz bize ulaştı.'),
                'helpful' => $review->helpful_count,
                'unhelpful' => $review->unhelpful_count,
            ]);
        }

        $back = url()->previous(route('reviews'));
        $back = str_starts_with($back, route('reviews')) ? $back : route('reviews');

        return redirect()->to($back.'#rv-'.$review->getKey(), 303)->with('helpful_review', $review->getKey());
    }

    /**
     * Published reviews of products whose page is open.
     *
     * @return Builder<Review>
     */
    private function published(): Builder
    {
        return Review::query()->published()->whereHas('product', fn (Builder $product) => $product->published());
    }

    /** @param  Builder<Review>  $query */
    private function order(Builder $query, string $sort): void
    {
        match ($sort) {
            'helpful' => $query->orderByDesc('helpful_count'),
            'rating_desc' => $query->orderByDesc('rating'),
            'rating_asc' => $query->orderBy('rating'),
            default => null,
        };

        $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /**
     * The shop's score over every published review.
     *
     * average is exact (the stars round it to a half, the figure to one
     * decimal); high is the share of 4 and 5 stars, high_suffix its Turkish
     * possessive ("%97’si", "%94’ü"; empty in English).
     *
     * @return array{total: int, average: float, distribution: array<int, int>, delivery: float|null, packaging: float|null, high: int, high_suffix: string}
     */
    private function summary(): array
    {
        $counts = $this->published()->toBase()->selectRaw('rating, count(*) as total')->groupBy('rating')->pluck('total', 'rating');
        $distribution = collect([5, 4, 3, 2, 1])->mapWithKeys(fn (int $stars): array => [$stars => (int) ($counts[$stars] ?? 0)])->all();
        $total = array_sum($distribution);
        $sum = collect($distribution)->map(fn (int $count, int $stars): int => $count * $stars)->sum();
        $aspects = $this->published()->toBase()
            ->selectRaw('avg(delivery_rating) as delivery, avg(packaging_rating) as packaging')
            ->first();
        $high = $total > 0 ? (int) round(($distribution[5] + $distribution[4]) * 100 / $total) : 0;

        return [
            'total' => $total,
            'average' => $total > 0 ? $sum / $total : 0.0,
            'distribution' => $distribution,
            'delivery' => $aspects?->delivery !== null ? (float) $aspects->delivery : null,
            'packaging' => $aspects?->packaging !== null ? (float) $aspects->packaging : null,
            'high' => $high,
            'high_suffix' => app()->getLocale() === 'tr' ? $this->possessive($high) : '',
        ];
    }

    /**
     * The third person possessive after a percentage read aloud (0–100):
     * "yüzde doksan yedi" → "’si", "yüzde kırk" → "’ı", "yüzde yüz" → "’ü".
     */
    private function possessive(int $percent): string
    {
        $suffixes = [
            0 => 'ı', 1 => 'i', 2 => 'si', 3 => 'ü', 4 => 'ü', 5 => 'i', 6 => 'sı', 7 => 'si', 8 => 'i', 9 => 'u',
            10 => 'u', 20 => 'si', 30 => 'u', 40 => 'ı', 50 => 'si', 60 => 'ı', 70 => 'i', 80 => 'i', 90 => 'ı', 100 => 'ü',
        ];
        $spoken = match (true) {
            $percent >= 100 => 100,
            $percent % 10 !== 0 => $percent % 10,
            default => $percent,
        };

        return '’'.$suffixes[$spoken];
    }

    /**
     * The latest customer photos: one a review, the newest first.
     *
     * @return list<array{image: string, ratio: string, handle: string, product: mixed}>
     */
    private function photos(): array
    {
        return $this->published()
            ->whereNotNull('photos')
            ->where('photos', '!=', '[]')
            ->with(['product' => fn ($query) => $query->withCardData()])
            ->latest('published_at')
            ->limit(self::PHOTOS)
            ->get()
            ->map(fn (Review $review): array => [
                'image' => (string) collect($review->photos)->first(),
                'ratio' => self::ratio((string) collect($review->photos)->first()),
                'handle' => (string) $review->author_name,
                'product' => $review->product,
            ])
            ->values()
            ->all();
    }

    /** The photo's own shape as the nearest media ratio, kept with its path (an upload never changes). */
    private static function ratio(string $path): string
    {
        return Cache::rememberForever('review-photo-ratio:'.sha1($path), function () use ($path): string {
            $disk = Storage::disk('public');
            $size = $disk->exists($path) ? @getimagesize($disk->path($path)) : false;

            if ($size === false || $size[1] === 0) {
                return '1x1';
            }

            return match (true) {
                $size[0] / $size[1] >= 1.2 => '3x2',
                $size[0] / $size[1] <= 0.9 => '4x5',
                default => '1x1',
            };
        });
    }
}
