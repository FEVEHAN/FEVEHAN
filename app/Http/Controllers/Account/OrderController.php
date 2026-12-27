<?php

namespace App\Http\Controllers\Account;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Returns\OrderCancellation;
use App\Domain\Returns\OrderLines;
use App\Domain\Returns\OrderPresenter;
use App\Domain\Returns\Reorder;
use App\Domain\Returns\ReturnWindow;
use App\Domain\Reviews\ReviewInbox;
use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\OrderCancelRequest;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\User;
use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Siparişlerim (pages_account.orders, order_detail, order_delivered,
 * order_cancel): the list by state with a search, one order with where
 * it is and what can be done with it, its invoice, its cancellation and
 * buying it again. Another customer's order answers 404 (OrderPolicy).
 */
class OrderController extends Controller
{
    public const PER_PAGE = 10;

    /** Tab key => the states it lists; null: every order. */
    public const TABS = [
        'all' => null,
        'open' => [OrderStatus::PendingPayment, OrderStatus::Processing, OrderStatus::Shipped],
        'delivered' => [OrderStatus::Delivered],
        'closed' => [OrderStatus::Returned, OrderStatus::PartiallyReturned, OrderStatus::Cancelled],
    ];

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $tab = array_key_exists((string) $request->query('status'), self::TABS) ? (string) $request->query('status') : 'all';
        $search = trim((string) $request->query('q', ''));

        $counts = [];

        foreach (self::TABS as $key => $statuses) {
            $counts[$key] = Order::query()->forUser($user)->when($statuses, fn (Builder $query) => $query->whereIn('status', $statuses))->count();
        }

        $orders = Order::query()
            ->forUser($user)
            ->when(self::TABS[$tab], fn (Builder $query, array $statuses) => $query->whereIn('status', $statuses))
            ->when($search !== '', fn (Builder $query) => $this->search($query, $search))
            ->with(['items.product.images', 'returns.items'])
            ->latestFirst()
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return view('pages.account.orders', [
            'orders' => $orders,
            'tab' => $tab,
            'counts' => $counts,
            'search' => $search,
        ]);
    }

    public function show(Order $order, ReviewInbox $reviews, OrderCancellation $cancellation): View
    {
        Gate::authorize('show', $order);

        $order->load([
            'items.product.images',
            'items.variant',
            'payments',
            'events',
            'returns.items',
            'reviews',
            'latestShipment',
        ]);

        return view('pages.account.order-detail', [
            'order' => $order,
            'presenter' => new OrderPresenter($order),
            'window' => new ReturnWindow($order),
            'cancellable' => $cancellation->quantities($order) !== [],
            'giftCards' => in_array($order->status, [OrderStatus::Cancelled, OrderStatus::Returned], true)
                ? new Collection
                : GiftCard::query()->whereIn('order_item_id', $order->items->modelKeys())->awaitingDelivery()->orderBy('id')->get(),
            'toReview' => $order->status->wasDelivered() && $order->status !== OrderStatus::Returned && ReviewInbox::isOpenFor($order)
                ? $reviews->reviewableLines($order)->reject(fn ($item): bool => $order->reviews->contains('product_id', $item->product_id))->values()
                : collect(),
        ]);
    }

    /**
     * The invoice: the e-Arşiv PDF once the integrator has written it
     * (local disk, invoices/ORD-2026-000318.pdf), until then a printable
     * page with the same lines.
     */
    public function invoice(Order $order): View|StreamedResponse
    {
        Gate::authorize('downloadInvoice', $order);

        $path = 'invoices/'.$order->number.'.pdf';

        if (Storage::disk('local')->exists($path)) {
            return Storage::disk('local')->download($path, $order->number.'.pdf', ['Content-Type' => 'application/pdf']);
        }

        $order->load(['items.product', 'payments']);

        return view('pages.account.order-invoice', [
            'order' => $order,
            'presenter' => new OrderPresenter($order),
        ]);
    }

    /** Every line that can be cancelled chosen; ?summary=1 with items[] and quantities[]: the amounts of that choice (js fields › live summary). */
    public function cancelForm(Request $request, Order $order, OrderCancellation $cancellation, OrderStatusTransitions $transitions): View
    {
        Gate::authorize('cancel', $order);

        $order->load(['items.product.images', 'items.variant', 'payments']);
        $open = $cancellation->quantities($order);
        $units = OrderLines::chosen($request, $open, $open);

        return view('pages.account.order-cancel', [
            'order' => $order,
            'presenter' => new OrderPresenter($order),
            'cancellation' => $cancellation,
            'open' => $open,
            'units' => $units,
            'parts' => $units === [] ? null : $transitions->cancelParts($order, $units),
            'pickup' => OrderCancellation::pickupTime($order),
        ]);
    }

    public function cancel(OrderCancelRequest $request, Order $order, OrderCancellation $cancellation): RedirectResponse
    {
        Gate::authorize('cancel', $order);

        $result = $cancellation->cancel($order, $request->units(), $request->validated('reason'));

        return redirect()->route('order-detail', $order)->setStatusCode(303)->with('status', match ($result) {
            OrderCancellation::CANCELLED => __('Siparişiniz iptal edildi. Ayrıntıları e-postayla da gönderdik.'),
            OrderCancellation::UPDATED => $order->refresh()->payable_amount > 0
                ? __('Seçtiğiniz ürünler siparişten çıkarıldı. Yeni toplam: :amount.', ['amount' => money($order->payable_amount)])
                : __('Seçtiğiniz ürünler siparişten çıkarıldı. Kalanı hediye kartınız karşıladı.'),
            default => __('İptal talebiniz alındı. Hazırlığı durdurup aynı gün size e-postayla haber vereceğiz.'),
        });
    }

    /**
     * The transfer-cancelled e-mail's “Yeniden Sipariş Ver” (a GET link): it
     * opens the order, whose button adds the lines to the cart, so neither a
     * mail scanner nor another site can fill the cart.
     */
    public function reorderLink(Order $order): RedirectResponse
    {
        Gate::authorize('show', $order);

        return redirect()->route('order-detail', $order);
    }

    public function reorder(Order $order, Reorder $reorder): RedirectResponse
    {
        Gate::authorize('buyAgain', $order);

        ['added' => $added, 'unavailable' => $unavailable] = $reorder($order);

        $redirect = $added === []
            ? redirect()->back(fallback: route('order-detail', $order))
            : redirect()->route('cart');

        if ($added !== []) {
            $redirect->with('status', trans_choice('{1} :count ürün sepetinize eklendi.|[2,*] :count ürün sepetinize eklendi.', count($added), ['count' => count($added)]));
        }

        if ($unavailable !== []) {
            $redirect->with('warning', __('Şu ürünler şu an eklenemedi: :names.', ['names' => implode(', ', $unavailable)]));
        }

        return $redirect->setStatusCode(303);
    }

    /** By number (“318”, “ORD-2026-000318”) or by a product's name in the order. */
    private function search(Builder $query, string $search): void
    {
        $term = mb_strtolower($search);
        $digits = preg_replace('/\D+/', '', $search);

        $query->where(function (Builder $query) use ($search, $term, $digits): void {
            $query->where('number', 'like', '%'.strtoupper($search).'%');

            if ($digits !== '') {
                $query->orWhere('number', 'like', '%'.$digits);
            }

            // The name is stored as JSON, its letters outside ASCII escaped (“G\u00fcl”).
            $escaped = trim((string) json_encode($term), '"');

            $query->orWhereHas('items', fn (Builder $items) => $items
                ->whereRaw('lower(name) like ?', ['%'.$term.'%'])
                ->orWhereRaw('lower(name) like ?', ['%'.$escaped.'%']));
        });
    }
}
