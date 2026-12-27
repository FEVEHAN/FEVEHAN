<?php

namespace App\Http\Controllers\Account;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\RefundDestination;
use App\Domain\Returns\OrderLines;
use App\Domain\Returns\OrderPresenter;
use App\Domain\Returns\ReturnRequestService;
use App\Domain\Returns\ReturnWindow;
use App\Enums\FormType;
use App\Enums\OrderStatus;
use App\Enums\RequestStatus;
use App\Events\FormSubmitted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Account\ReturnStoreRequest;
use App\Models\FormSubmission;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * İadelerim (pages_account.return_request, returns, return_detail): a
 * return in three short steps on one page, the list of returns with the
 * orders that can still be returned, one return with its drop-off code.
 * Another customer's order or return answers 404.
 */
class ReturnController extends Controller
{
    /** The first line that can be returned chosen; ?summary=1 with items[] and quantities[]: the amounts of that choice (js fields › live summary). */
    public function create(Request $request, Order $order): View
    {
        Gate::authorize('requestReturn', $order);

        $order->load(['items.product.images', 'items.variant', 'returns.items', 'payments']);
        $window = new ReturnWindow($order);
        $open = $order->items->mapWithKeys(fn (OrderItem $item): array => [(int) $item->getKey() => $window->returnableQuantity($item)])->filter()->all();
        $units = OrderLines::chosen($request, $open, array_slice($open, 0, 1, true));
        $parts = $window->refundParts($units);

        return view('pages.account.return-request', [
            'order' => $order,
            'window' => $window,
            'presenter' => new OrderPresenter($order),
            'units' => $units,
            'parts' => $parts,
            'points' => $window->points($units),
            'destination' => RefundDestination::ofAmount($order, $parts['total'], $window->addedPart($units)),
            'toGiftCard' => $window->returnsToGiftCard(),
            'needsAccount' => $window->needsRefundAccount(),
        ]);
    }

    public function store(ReturnStoreRequest $request, Order $order, ReturnRequestService $returns): RedirectResponse
    {
        Gate::authorize('requestReturn', $order);

        $return = $returns->create(
            $order,
            $request->quantities(),
            $request->reasons(),
            (string) $request->validated('return_method'),
            (string) $request->validated('refund_method'),
            array_values((array) $request->file('photos', [])),
            unopened: $request->unopened(),
            account: $request->account(),
        );

        return redirect()->route('return-detail', $return)->setStatusCode(303)
            ->with('status', __('İade talebiniz alındı. İade kodunuz aşağıda; e-postayla da gönderdik.'));
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        $returns = ReturnRequest::query()
            ->where('user_id', $user->getKey())
            ->with(['order.payments', 'items.orderItem.product.images', 'paymentRefunds'])
            ->latest()
            ->latest('id')
            ->get();

        $returnable = Order::query()
            ->forUser($user)
            ->ofStatus(OrderStatus::Delivered, OrderStatus::PartiallyReturned)
            ->where('delivered_at', '>=', now()->subDays((int) config('shop.return_days'))->startOfDay())
            ->with(['items.product.images', 'returns.items'])
            ->latestFirst()
            ->get()
            ->map(fn (Order $order): ReturnWindow => new ReturnWindow($order))
            ->filter(fn (ReturnWindow $window): bool => $window->isOpen())
            ->values();

        return view('pages.account.returns', [
            'returns' => $returns,
            'returnable' => $returnable,
        ]);
    }

    /**
     * “Boş Kap Gönder”: the team arranges a free pickup from the default
     * address and writes loyalty.container points for each jar checked at
     * the workshop. One open request at a time.
     */
    public function emptyJars(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $open = FormSubmission::query()
            ->where('user_id', $user->getKey())
            ->where('type', FormType::EmptyJars)
            ->where('status', RequestStatus::Received)
            ->exists();

        if (! $open) {
            $address = $user->addresses()->with(['city', 'district', 'place'])->orderByDesc('is_default')->first();

            $submission = FormSubmission::query()->create([
                'type' => FormType::EmptyJars,
                'user_id' => $user->getKey(),
                'name' => $user->full_name,
                'email' => $user->email,
                'phone' => $user->phone,
                'data' => array_filter(['address' => $address?->toSnapshot()]),
                'locale' => app()->getLocale(),
                'ip_address' => $request->ip(),
            ]);

            FormSubmitted::dispatch($submission);
        }

        return redirect()->route('returns')->setStatusCode(303)
            ->with('status', __('Boş kap gönderiminiz alındı. Kurye için size e-postayla gün ve saat önereceğiz.'));
    }

    public function show(ReturnRequest $return, OrderStatusTransitions $transitions): View
    {
        Gate::authorize('show', $return);

        $return->load(['order.payments', 'order.items.product', 'order.returns.items', 'items.orderItem.product.images', 'items.orderItem.variant', 'paymentRefunds']);
        $units = $return->items->groupBy('order_item_id')->map(fn (Collection $lines): int => (int) $lines->sum('quantity'))->all();

        return view('pages.account.return-detail', [
            'return' => $return,
            'parts' => $transitions->refundParts($return),
            'points' => (new ReturnWindow($return->order))->points($units, $return),
            'renewable' => $transitions->canRenewReturnCode($return),
        ]);
    }

    /** “Yeni Kod Al”: the drop-off code's days are over and the parcel is still with the customer. */
    public function renewCode(ReturnRequest $return, OrderStatusTransitions $transitions): RedirectResponse
    {
        Gate::authorize('show', $return);

        try {
            $transitions->renewReturnCode($return);
        } catch (DomainException) {
            return redirect()->route('return-detail', $return)->setStatusCode(303);
        }

        return redirect()->route('return-detail', $return)->setStatusCode(303)
            ->with('status', __('Yeni iade kodunuz hazır; e-postayla da gönderdik.'));
    }
}
