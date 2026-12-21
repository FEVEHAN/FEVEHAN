<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Returns\OrderPresenter;
use App\Domain\Returns\ReturnPresenter;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\TrackingRequest;
use App\Models\Order;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Guest order tracking (pages_account.py › order_tracking): the order
 * number and the e-mail or phone used in it; the answer in the shape of the
 * account's order page, without the address or the products (privacy). A
 * return's number shows the return (an exchange: its own parcel). What was
 * found is kept in the session for half an hour, for the page that follows
 * (PRG) and a refresh; a shared computer does not keep it longer.
 */
class OrderTrackingController extends Controller
{
    public const SESSION_KEY = 'tracking.order';

    /** Minutes the answer stays on the page. */
    public const KEEP_MINUTES = 30;

    public function show(Request $request): View
    {
        /* The e-mails link here with ?order_number=ord-… (or iad-… for an exchange parcel): the field starts filled. */
        $linked = TrackingRequest::number($request->query('order_number'));
        $linked = preg_match('/^(ORD|IAD)-\d{4}-\d{6}$/', $linked) === 1 ? $linked : null;

        $record = $request->session()->has('errors') ? null : $this->found($request);

        /* A link to another order asks for that one; the last answer does not stand in for it. */
        if ($linked !== null && $record?->number !== $linked) {
            $record = null;
        }

        $order = $record instanceof Order ? $record : null;
        $return = $record instanceof ReturnRequest ? $record : null;

        return view('pages.checkout.order-tracking', [
            'order' => $order,
            'return' => $return,
            'number' => $record->number ?? $linked,
            'presenter' => $order !== null ? new OrderPresenter($order) : null,
            'returnPresenter' => $return !== null ? new ReturnPresenter($return) : null,
            'joined' => $order !== null && $order->user instanceof User && ! $order->user->hasPassword(),
        ]);
    }

    public function lookup(TrackingRequest $request): RedirectResponse
    {
        $record = $request->record();

        if ($record === null) {
            $request->session()->forget(self::SESSION_KEY);

            throw ValidationException::withMessages([
                'order_number' => __('Bu numara ve iletişim bilgisiyle eşleşen sipariş bulunamadı. Onay e-postasındaki numarayı ve siparişte kullandığınız bilgiyi kontrol edin.'),
            ]);
        }

        $request->session()->put(self::SESSION_KEY, [
            'type' => $record instanceof ReturnRequest ? 'return' : 'order',
            'id' => (int) $record->getKey(),
            'at' => now()->getTimestamp(),
        ]);

        return redirect()->to(route('order-tracking').'#tr-result', 303);
    }

    private function found(Request $request): Order|ReturnRequest|null
    {
        $kept = $request->session()->get(self::SESSION_KEY);

        if (! is_array($kept) || (int) ($kept['at'] ?? 0) < now()->subMinutes(self::KEEP_MINUTES)->getTimestamp()) {
            $request->session()->forget(self::SESSION_KEY);

            return null;
        }

        return ($kept['type'] ?? null) === 'return'
            ? ReturnRequest::query()->with(['order.shipments', 'order.payments'])->find($kept['id'])
            : Order::query()->with(['events', 'items.product', 'returns', 'latestShipment', 'shipments', 'user'])->find($kept['id']);
    }
}
