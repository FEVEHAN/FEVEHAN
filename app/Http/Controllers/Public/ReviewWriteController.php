<?php

namespace App\Http\Controllers\Public;

use App\Domain\Orders\OrderAccess;
use App\Domain\Reviews\ReviewInbox;
use App\Domain\Reviews\ReviewSubmission;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ReviewStoreRequest;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Review;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The review form of a delivered order (pages_account.review_write,
 * /degerlendir/ord-2026-000287): opened from the delivered e-mail with a
 * signed link and no sign-in, or by the order's customer from the account
 * (the stars chosen there come along: ?product=…&rating=4 or
 * ?rating[amber-ve-sedir]=4). The e-mail's star (?rating=5) is preselected; the
 * other products start at 5; a product already reviewed shows the review
 * to edit. Without a valid signature a guest is sent to sign in; a signed
 * in customer who does not own the order gets 404.
 */
class ReviewWriteController extends Controller
{
    /** Query keys the e-mail and the account pages add to a signed link. */
    public const UNSIGNED_QUERY = ['rating', 'product', 'order_number'];

    /** Hours a form opened from a signed link stays sendable. */
    public const FORM_HOURS = 24;

    public function show(Request $request, Order $order, ReviewInbox $inbox): View|RedirectResponse
    {
        if (($denied = $this->deny($request, $order)) !== null) {
            return $denied;
        }

        OrderAccess::keepSignedAcrossLanguages($request, 'review-write', ['order' => $order], self::UNSIGNED_QUERY);

        $order->load(['items.product.images', 'items.variant', 'reviews', 'user']);
        $reviews = $order->reviews->keyBy('product_id');
        $closed = $this->windowClosed($request, $order);
        $lines = $inbox->reviewableLines($order)
            ->when($closed, fn (Collection $lines): Collection => $lines->filter(fn (OrderItem $item): bool => $reviews->has($item->product_id))->values());

        return view('pages.public.review-write', [
            'order' => $order,
            'closed' => $closed,
            'windowDays' => ReviewInbox::windowDays(),
            'lines' => $lines,
            'reviews' => $reviews,
            'ratings' => $this->ratings($request, $lines, $reviews),
            'action' => $this->action($request, $order),
            'initials' => app(ReviewSubmission::class)->author($order, true),
        ]);
    }

    public function store(ReviewStoreRequest $request, Order $order, ReviewSubmission $submission, ReviewInbox $inbox): RedirectResponse
    {
        if (($denied = $this->deny($request, $order)) !== null) {
            return $denied;
        }

        $order->load(['items.product', 'items.variant', 'reviews', 'user']);
        $bySlug = $inbox->reviewableLines($order)->keyBy(fn (OrderItem $item): string => (string) $item->product->slug);
        $request->ensureProductsAreIn($bySlug->keys()->all());

        if ($this->windowClosed($request, $order)) {
            $this->ensureOnlyEdits($request, $order, $bySlug);
        }

        $entries = [];

        foreach ((array) $request->validated('reviews') as $slug => $entry) {
            $item = $bySlug->get((string) $slug);

            $entries[(int) $item->getKey()] = [
                'rating' => (int) $entry['rating'],
                'body' => $entry['body'] ?? null,
                'photos' => array_values((array) $request->file('reviews.'.$slug.'.photos', [])),
                'video' => $request->file('reviews.'.$slug.'.video'),
            ];
        }

        $saved = $submission->submit(
            $order,
            $entries,
            $request->filled('delivery_rating') ? (int) $request->validated('delivery_rating') : null,
            $request->filled('packaging_rating') ? (int) $request->validated('packaging_rating') : null,
            $request->boolean('show_initials_only'),
        );

        $message = trans_choice(
            '{1} Teşekkürler! Değerlendirmeniz kontrol edilip 1 iş günü içinde yayınlanır.|[2,*] Teşekkürler! :count değerlendirmeniz kontrol edilip 1 iş günü içinde yayınlanır.',
            max(1, $saved->count()),
            ['count' => $saved->count()],
        );

        $owner = $request->user() !== null && (int) $request->user()->getKey() === (int) $order->user_id;

        return ($owner
            ? redirect()->route('account-reviews')
            : redirect()->to(URL::temporarySignedRoute('review-write', now()->addHours(self::FORM_HOURS), ['order' => $order])))
            ->setStatusCode(303)
            ->with('status', $message);
    }

    /** Null when the visitor may write; otherwise where they go (sign in) or 404. */
    private function deny(Request $request, Order $order): ?RedirectResponse
    {
        $user = $request->user();
        $owner = $user !== null && (int) $user->getKey() === (int) $order->user_id;
        $signed = $request->hasValidSignatureWhileIgnoring(self::UNSIGNED_QUERY);

        if (! $owner && ! $signed) {
            if ($user !== null) {
                abort(404);
            }

            return redirect()->guest(route('login'));
        }

        abort_unless($order->status->wasDelivered() && $order->status !== OrderStatus::Returned, 404);

        return null;
    }

    /**
     * Whether the time for a first review has passed for this visit: the
     * order's customer coming without the e-mail's signed link, after the
     * days the account lists the order's products (ReviewInbox::isOpenFor,
     * config shop.review_days). The signed link keeps its own life
     * (SignedLinks::REVIEW_DAYS); a review already written stays editable.
     */
    private function windowClosed(Request $request, Order $order): bool
    {
        return ! $request->hasValidSignatureWhileIgnoring(self::UNSIGNED_QUERY) && ! ReviewInbox::isOpenFor($order);
    }

    /**
     * After the window only a review already written may be sent again;
     * a first review refuses the whole form, with the reason.
     *
     * @param  Collection<string, OrderItem>  $bySlug
     *
     * @throws ValidationException
     */
    private function ensureOnlyEdits(ReviewStoreRequest $request, Order $order, Collection $bySlug): void
    {
        $late = collect(array_keys((array) $request->validated('reviews')))
            ->map(strval(...))
            ->reject(fn (string $slug): bool => $order->reviews->contains('product_id', $bySlug->get($slug)?->product_id));

        if ($late->isEmpty()) {
            return;
        }

        throw ValidationException::withMessages($late
            ->mapWithKeys(fn (string $slug): array => ['reviews.'.$slug => self::closedMessage()])
            ->all());
    }

    /** Why a first review can no longer be written from the account. */
    public static function closedMessage(): string
    {
        $days = ReviewInbox::windowDays();

        return trans_choice(
            '{1} Ürünler, teslimat gününü izleyen :count gün içinde değerlendirilebilir; bu siparişin süresi doldu.|[0,*] Ürünler, teslimat gününü izleyen :count gün içinde değerlendirilebilir; bu siparişin süresi doldu.',
            $days,
            ['count' => $days],
        );
    }

    /** The form's address: the plain route for the owner, a signed one from an e-mail link. */
    private function action(Request $request, Order $order): string
    {
        $user = $request->user();

        if ($user !== null && (int) $user->getKey() === (int) $order->user_id) {
            return route('review-write.store', $order);
        }

        return URL::temporarySignedRoute('review-write.store', now()->addHours(self::FORM_HOURS), ['order' => $order]);
    }

    /**
     * The stars each product opens with: the one chosen before (the e-mail,
     * the account pages), the review being edited, else 5.
     *
     * @param  Collection<int, OrderItem>  $lines
     * @param  Collection<int, Review>  $reviews
     * @return array<string, int>
     */
    private function ratings(Request $request, Collection $lines, Collection $reviews): array
    {
        $given = $request->query('rating');
        $focus = (string) $request->query('product', '');
        $ratings = [];

        foreach ($lines as $index => $item) {
            $slug = (string) $item->product->slug;
            $chosen = match (true) {
                is_array($given) => $given[$slug] ?? null,
                $given !== null && ($focus === $slug || ($focus === '' && $index === 0)) => $given,
                default => null,
            };
            $chosen = is_numeric($chosen) ? (int) $chosen : null;

            $ratings[$slug] = $chosen !== null && $chosen >= 1 && $chosen <= 5
                ? $chosen
                : (int) ($reviews->get($item->product_id)?->rating ?? 5);
        }

        return $ratings;
    }
}
