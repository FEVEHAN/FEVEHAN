<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Content\SupportHours;
use App\Domain\Orders\ConfirmOrder;
use App\Domain\Orders\OrderAccess;
use App\Domain\Payments\CardPayment;
use App\Domain\Payments\Installments;
use App\Domain\Payments\InvalidPaymentResponse;
use App\Domain\Payments\PaymentException;
use App\Domain\Payments\PaymentManager;
use App\Domain\Payments\PaymentRedirect;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The card's way through the bank (pages_checkout.py › payment_3ds,
 * payment_failed, order_pay): the hand-over page, the provider's answer
 * (payment.callback, CSRF-exempt, signature checked), the refusal page
 * and the payment link of an order still waiting for its money.
 */
class PaymentController extends Controller
{
    public function __construct(private PaymentManager $payments, private CardPayment $card) {}

    /** The hand-over: what is paid, to whom; the bank's page opens by itself. */
    public function threeDs(Request $request): View|RedirectResponse
    {
        $pending = (array) $request->session()->get(CheckoutController::PAYMENT_KEY, []);
        $order = isset($pending['order']) ? Order::query()->with('payments')->find((int) $pending['order']) : null;

        if ($order === null || ! is_array($pending['redirect'] ?? null)) {
            return redirect()->route('checkout');
        }

        if (! ConfirmOrder::awaitsCard($order)) {
            return redirect()->route('order-confirmation', $order);
        }

        $redirect = PaymentRedirect::fromArray($pending['redirect']);
        [$action, $fields] = $this->formOf($redirect);
        $payment = $order->payments->sortByDesc('id')->first();

        return view('pages.checkout.payment-3ds', [
            'order' => $order,
            'payment' => $payment,
            'action' => $action,
            'method' => $redirect->method,
            'fields' => $fields,
        ]);
    }

    /**
     * The provider's answer. The browser comes back here from the bank
     * (iyzico, the test driver) without the shop's cookie (SameSite), so
     * this request's session gets a name of its own and the customer's is
     * left alone; the way on is a short-lived signed address. PayTR calls
     * from its server and wants “OK”.
     */
    public function callback(Request $request, string $provider): Response|RedirectResponse
    {
        if ($request->hasSession()) {
            $request->session()->setName('payment_callback');
        }

        try {
            $gateway = $this->payments->gateway($provider);
        } catch (PaymentException) {
            abort(404);
        }

        try {
            $result = $gateway->complete($request);
            $payment = $this->card->finish($gateway, $result);
        } catch (InvalidPaymentResponse $exception) {
            report($exception);

            return $gateway->notifiesServer()
                ? response('FAIL', 400, ['Content-Type' => 'text/plain'])
                : redirect()->route('cart', [], 303);
        } catch (PaymentException $exception) {
            report($exception);

            return $gateway->notifiesServer()
                ? response('FAIL', 503, ['Content-Type' => 'text/plain'])
                : redirect()->route('cart', [], 303);
        }

        if ($gateway->notifiesServer()) {
            return response('OK', 200, ['Content-Type' => 'text/plain']);
        }

        $order = $payment->order;

        abort_if($order === null, 404);

        return $payment->status === PaymentStatus::Paid
            ? redirect()->to(OrderAccess::signedRoute('order-confirmation', $order), 303)
            : redirect()->to(OrderAccess::signedRoute('payment-failed', $order), 303);
    }

    /** The bank said no: nothing charged, the products held, other ways to pay. */
    public function failed(Request $request): View|RedirectResponse
    {
        $order = Order::query()->where('number', strtoupper((string) $request->query('order', '')))->first();

        if ($order === null) {
            return redirect()->route('checkout');
        }

        abort_unless(OrderAccess::allows($request, $order), 404);

        if ($request->hasValidSignature()) {
            OrderAccess::remember($request, $order);
        }

        if (! ConfirmOrder::awaitsCard($order)) {
            return redirect()->route('order-confirmation', $order);
        }

        $order->load(['items.product', 'items.variant', 'payments']);
        $payment = $order->payments->sortByDesc('id')->first();
        $placed = $order->placed_at ?? $order->created_at;
        $held = max(0, (int) config('loyalty.reservation_minutes', 30) - (int) ($placed?->diffInMinutes(now()) ?? 0));

        return view('pages.checkout.payment-failed', [
            'order' => $order,
            'code' => CardPayment::failureCode($payment instanceof Payment ? $payment : null),
            'held' => $held,
            'open' => SupportHours::team()->isOpen(),
        ]);
    }

    /**
     * The payment link (signed, time-limited; or the session that placed
     * the order, or its owner): card only, the same card fields and 3D
     * Secure as checkout.
     */
    public function pay(Request $request, Order $order): View|RedirectResponse
    {
        abort_unless(OrderAccess::allows($request, $order), 404);

        if ($order->payment_status === PaymentStatus::Paid) {
            return redirect()->route('order-confirmation', $order);
        }

        abort_unless($order->status === OrderStatus::PendingPayment, 404);

        if ($request->hasValidSignature()) {
            OrderAccess::remember($request, $order);
        }

        $order->load(['items.product', 'items.variant', 'user']);
        $expires = $request->hasValidSignature() && $request->query('expires') !== null
            ? CarbonImmutable::createFromTimestamp((int) $request->query('expires'), config('app.timezone'))
            : null;

        $base = self::instalmentBase($order);
        $rest = $order->payable_amount - (int) $order->getAttribute('installment_fee') - $base;

        return view('pages.checkout.order-pay', [
            'order' => $order,
            'expires' => $expires,
            'base' => $base + $rest,
            'plans' => array_map(fn (array $plan): array => ['count' => $plan['count'], 'total' => $plan['total'] + $rest], Installments::plans($base, Installments::cap($order->items->pluck('product_id')))),
            'cards' => $order->user_id !== null && $request->user()?->getKey() === $order->user_id
                ? PaymentMethod::query()->where('user_id', $order->user_id)->orderByDesc('is_default')->get()
                : collect(),
        ]);
    }

    /** “Öde” on the payment link: a new card attempt for the order. */
    public function retry(Request $request, Order $order): RedirectResponse
    {
        abort_unless(OrderAccess::allows($request, $order), 404);

        if ($order->payment_status === PaymentStatus::Paid) {
            return redirect()->route('order-confirmation', $order, 303);
        }

        abort_unless($order->status === OrderStatus::PendingPayment, 404);

        $data = $request->validate([
            'payment_token' => ['nullable', 'string', 'max:500'],
            'saved_card_id' => ['nullable', 'string', 'max:20'],
            'installments' => ['nullable', 'integer', Rule::in(array_keys((array) config('payments.installments', [1 => '0'])))],
            'accept_terms' => ['accepted'],
        ], [
            'installments.*' => __('Listeden bir taksit seçeneği seçin.'),
            'accept_terms.*' => __('Devam etmek için sözleşmeleri onaylayın.'),
        ]);

        $savedCard = ctype_digit((string) ($data['saved_card_id'] ?? '')) && $request->user() !== null
            ? PaymentMethod::query()->where('user_id', $request->user()->getKey())->find((int) $data['saved_card_id'])
            : null;

        $count = (int) ($data['installments'] ?? 1);
        $base = self::instalmentBase($order);

        if (! Installments::allows($base, $count, Installments::cap($order->items->pluck('product_id')))) {
            throw ValidationException::withMessages(['installments' => __('Listeden bir taksit seçeneği seçin.')]);
        }

        $this->reprice($order, Installments::interest($base, $count));
        OrderAccess::remember($request, $order);

        try {
            $redirect = $this->card->begin($order, $count, (string) $request->ip(), $data['payment_token'] ?? null, $savedCard);
        } catch (PaymentException) {
            throw ValidationException::withMessages(['payment_token' => __('Ödeme sayfası açılamadı. Birkaç dakika sonra yeniden deneyin ya da havaleyle ödeyin.')]);
        }

        $request->session()->put(CheckoutController::PAYMENT_KEY, ['order' => $order->getKey(), 'redirect' => $redirect->toArray()]);

        return redirect()->route('payment-3ds', [], 303);
    }

    /** What the instalment interest is counted on: the amount due without shipping or interest. */
    private static function instalmentBase(Order $order): int
    {
        return max(0, $order->payable_amount - (int) $order->getAttribute('installment_fee') - (int) $order->shipping_total);
    }

    /** The interest of the plan chosen on the payment link goes into the order's total. */
    private function reprice(Order $order, int $interest): void
    {
        $fee = (int) $order->getAttribute('installment_fee');

        if ($interest === $fee) {
            return;
        }

        $grand = (int) $order->grand_total - $fee + $interest;
        $vat = (int) config('shop.vat_rate', 20);

        $order->forceFill([
            'installment_fee' => $interest,
            'grand_total' => $grand,
            'tax_total' => $grand - intdiv($grand * 100, 100 + $vat),
        ])->save();
    }

    /**
     * The form's action and fields: a GET form drops the query of its
     * action, so the query goes into hidden fields.
     *
     * @return array{0: string, 1: array<string, string>}
     */
    private function formOf(PaymentRedirect $redirect): array
    {
        if ($redirect->method === 'POST') {
            return [$redirect->url, $redirect->fields];
        }

        $query = [];
        parse_str((string) parse_url($redirect->url, PHP_URL_QUERY), $query);
        $action = strtok($redirect->url, '?') ?: $redirect->url;

        return [$action, array_map('strval', array_filter($query, 'is_scalar')) + $redirect->fields];
    }
}
