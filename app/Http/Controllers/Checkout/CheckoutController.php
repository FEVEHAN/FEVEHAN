<?php

namespace App\Http\Controllers\Checkout;

use App\Domain\Analytics\Ga4;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Cart\CartLine;
use App\Domain\Cart\CartService;
use App\Domain\Checkout\TypedFields;
use App\Domain\Orders\ConfirmOrder;
use App\Domain\Orders\DeliveryPlan;
use App\Domain\Orders\OrderAccess;
use App\Domain\Orders\OrderAddOns;
use App\Domain\Orders\OrderException;
use App\Domain\Orders\OrderReservations;
use App\Domain\Orders\PlaceOrder;
use App\Domain\Orders\StorePickup;
use App\Domain\Payments\CardPayment;
use App\Domain\Payments\Installments;
use App\Domain\Payments\PaymentException;
use App\Domain\Product\WishlistService;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Events\CheckoutStarted;
use App\Http\Controllers\Controller;
use App\Http\Requests\Checkout\CartUpdateRequest;
use App\Http\Requests\Checkout\CheckoutRequest;
use App\Http\Requests\Checkout\PasswordRequest;
use App\Models\Address;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Checkout (pages_checkout.py › checkout, confirmation; decisions 0105,
 * 0106, 0109). One page, five steps: the contact (a guest's e-mail; a
 * member's account), the delivery address, the invoice, the carrier with
 * the gift, the payment. Placing the order takes the stock, the code, the
 * gift card and the points at once (PlaceOrder); a card goes to the bank
 * (3D Secure), a transfer or cash on delivery is confirmed right away.
 */
class CheckoutController extends Controller
{
    /** The card attempt waiting for the payment-3ds page: order id and the bank's form. */
    public const PAYMENT_KEY = 'checkout.payment';

    public function __construct(private CartService $cart) {}

    public function show(Request $request, TypedFields $typedFields): View|RedirectResponse
    {
        if ($this->cart->isEmpty()) {
            return redirect()->route('cart');
        }

        $typedFields->restore($request);

        $user = $request->user();

        if ($user !== null) {
            $this->started((string) $user->email);
        } else {
            /* “Giriş Yapın” in the contact step: back here once signed in. */
            redirect()->setIntendedUrl(route('checkout'));
        }

        return view('pages.checkout.checkout', $this->form($user));
    }

    /**
     * The checkout form, or the cart form sent on to checkout (“Ödemeye
     * Geç”, an express button under the cart): the cart is saved, then
     * checkout opens.
     */
    public function store(Request $request, PlaceOrder $place, CardPayment $card, OrderReservations $reservations): RedirectResponse
    {
        if (! $request->has('accept_terms') && ($request->has('checkout') || $request->has('items') || $request->has('update'))) {
            return $this->fromCart($request);
        }

        $email = trim((string) ($request->user()?->email ?? $request->input('email', '')));

        if ($email !== '' && Validator::make(['email' => $email], ['email' => 'email:rfc'])->passes()) {
            $this->started($email);
        }

        $form = app(CheckoutRequest::class);
        $data = $form->checkoutData();

        $this->abandonEarlierAttempts($request, $reservations);

        try {
            $order = $place->handle($data, $request->user());
        } catch (OrderException $exception) {
            if ($exception->field === 'cart') {
                return redirect()->route('cart', [], 303)->withErrors(['cart' => $exception->getMessage()]);
            }

            throw ValidationException::withMessages([$exception->field => $exception->getMessage()]);
        }

        OrderAccess::remember($request, $order);

        if (($clientId = Ga4::validClientId($request->input('ga_client_id'))) !== null) {
            $order->forceFill(['ga_client_id' => $clientId])->saveQuietly();
        }

        if ($order->payment_method !== PaymentMethodType::Card) {
            app(ConfirmOrder::class)->placed($order);
            $this->cart->clear();

            return redirect()->route('order-confirmation', $order, 303);
        }

        if ($order->payable_amount === 0) {
            $this->settleWithoutCard($order);
            $this->cart->clear();

            return redirect()->route('order-confirmation', $order, 303);
        }

        $savedCard = $data->savedCardId !== null && $request->user() !== null
            ? PaymentMethod::query()->where('user_id', $request->user()->getKey())->find($data->savedCardId)
            : null;

        try {
            $redirect = $card->begin($order, $data->installments, (string) $request->ip(), $data->paymentToken, $savedCard, [
                'cart_id' => $this->cart->cart()?->getKey(),
                'save_card' => $data->saveCard && $request->user() !== null,
            ]);
        } catch (PaymentException) {
            $reservations->abandon($order);

            throw ValidationException::withMessages(['payment_token' => __('Ödeme sayfası açılamadı. Birkaç dakika sonra yeniden deneyin ya da havaleyle ödeyin.')]);
        }

        $request->session()->put(self::PAYMENT_KEY, ['order' => $order->getKey(), 'redirect' => $redirect->toArray()]);

        return redirect()->route('payment-3ds', [], 303);
    }

    /**
     * The confirmation: only for the session that placed the order, its
     * owner or the bank's signed way back; anyone else gets 404. A card
     * order still waiting for the bank shows the waiting state. An order
     * cancelled since says so: its owner gets the order's own page, a
     * visitor without an account what happened to the money. added, refused:
     * the payment for one more product the bank's page returned from.
     */
    public function complete(Request $request, Order $order, OrderAddOns $addOns): View|RedirectResponse
    {
        if (! OrderAccess::allows($request, $order)) {
            abort_unless(OrderAccess::hasExpiredLink($request), 404);

            return OrderAccess::lookUp($order);
        }

        if ($request->hasValidSignature()) {
            OrderAccess::remember($request, $order);
            OrderAccess::keepSignedAcrossLanguages($request, 'order-confirmation', ['order' => $order] + Arr::only($request->query(), ['added', 'refused']));
        }

        $order->loadMissing(['items.product', 'items.variant', 'payments', 'user']);

        if (ConfirmOrder::awaitsCard($order)) {
            $last = $order->payments->sortByDesc('id')->first();

            if ($last instanceof Payment && $last->status === PaymentStatus::Failed) {
                return redirect()->route('payment-failed', ['order' => $order->number]);
            }

            return view('pages.checkout.payment-waiting', ['order' => $order]);
        }

        $isOwner = $request->user() !== null && (int) $request->user()->getKey() === (int) $order->user_id;

        if ($order->status === OrderStatus::Cancelled) {
            return $isOwner
                ? redirect()->route('order-detail', $order)
                : view('pages.checkout.order-cancelled', ['order' => $order]);
        }

        $user = $order->user;
        $sameSession = $request->user() === null || $isOwner;
        $newAccount = (bool) $order->getAttribute('account_created') && $user instanceof User && ! $user->hasPassword() && $sameSession;

        return view('pages.checkout.order-confirmation', [
            'order' => $order,
            'transfer' => $order->payment_method === PaymentMethodType::BankTransfer && $order->payment_status === PaymentStatus::Pending,
            'newAccount' => $newAccount,
            'addOn' => $addOns->offer($order),
            'addOnResult' => $addOns->result($order, (int) $request->query('added', '0'), (int) $request->query('refused', '0')),
        ]);
    }

    /** “Şifremi Kaydet” on the confirmation: the first password of the account the order opened. */
    public function setPassword(PasswordRequest $request, Order $order): RedirectResponse
    {
        abort_unless(OrderAccess::allows($request, $order), 404);

        $user = $order->user;

        if (! $user instanceof User || ! (bool) $order->getAttribute('account_created') || $user->hasPassword()) {
            return redirect()->route('order-confirmation', $order, 303);
        }

        $user->forceFill(['password' => (string) $request->validated('password'), 'password_changed_at' => now()])->save();

        if (Auth::id() !== $user->getKey()) {
            SignInRecorder::method('order');
            Auth::login($user);
            $request->session()->regenerate();
        }

        return redirect()->route('order-confirmation', $order, 303)->with('status', __('Şifreniz kaydedildi; hesabınız artık sizin.'));
    }

    /**
     * Everything the checkout page shows.
     *
     * @return array<string, mixed>
     */
    public function form(?User $user): array
    {
        $lines = $this->cart->lines();
        $totals = $this->cart->totals();
        $plan = new DeliveryPlan(cityId: ($defaultCity = $user?->addresses()->orderByDesc('is_default')->value('city_id')) !== null ? (int) $defaultCity : null);
        $physical = $lines->contains(fn (CartLine $line): bool => $line->isPhysical());
        $goods = $totals->subtotal - $totals->discount + $totals->giftWrap;
        $balance = $totals->giftCardCode !== null ? $totals->giftCardBalance : 0;
        $base = max(0, $goods - min($balance, $goods));
        $net = max(0, $base - $totals->pointsValue);
        $shipping = $physical ? $totals->shipping : 0;
        $cart = $this->cart->cart();
        $addresses = $user !== null
            ? Address::query()->where('user_id', $user->getKey())->with(['city', 'district', 'place'])->orderByDesc('is_default')->latest('id')->get()
            : collect();

        return [
            'lines' => $lines,
            'totals' => $totals,
            'user' => $user,
            'email' => $cart?->email,
            'cartModel' => $cart,
            'physical' => $physical,
            'base' => $base,
            'total' => $net + $shipping,
            'shippingFee' => $shipping,
            'methods' => $physical ? $plan->methods($shipping) : [],
            'pickupPoints' => DeliveryPlan::pickupPoints(),
            'pickupStores' => StorePickup::options(),
            'days' => $plan->days(),
            'dateMin' => $plan->dateMin(),
            'dateMax' => $plan->dateMax(),
            'installments' => Installments::plans($net, Installments::cap($lines->pluck('productId'))),
            'cod' => PlaceOrder::allowsCashOnDelivery($lines, $net + $shipping + (int) config('shop.cod_fee')),
            'addresses' => $addresses,
            'billingAddress' => $addresses->firstWhere('is_billing_default', true),
            'cards' => $user !== null ? PaymentMethod::query()->where('user_id', $user->getKey())->orderByDesc('is_default')->latest('id')->get() : collect(),
            'giftWrap' => (bool) ($cart?->gift_wrap ?? false),
            'giftMessage' => (string) ($cart?->gift_message ?? ''),
        ];
    }

    /** The cart form posted to checkout: saved as on the cart page, then on to checkout. */
    private function fromCart(Request $request): RedirectResponse
    {
        $form = app(CartUpdateRequest::class);
        app(CartController::class)->apply($form, app(WishlistService::class));

        if ($this->cart->isEmpty()) {
            return redirect()->route('cart', [], 303);
        }

        return redirect()->route('checkout', array_filter(['express' => $request->input('express')]), 303);
    }

    /**
     * The checkout learnt the e-mail of a full cart: it is kept on the cart
     * and the abandoned-cart clock starts (CheckoutStarted, once per address).
     */
    private function started(string $email): void
    {
        $cart = $this->cart->cart();

        if ($cart === null || $this->cart->isEmpty()) {
            return;
        }

        $email = mb_strtolower($email);
        $first = $cart->getAttribute('checkout_started_at') === null || mb_strtolower((string) $cart->email) !== $email;

        if (! $first) {
            return;
        }

        $cart->forceFill(['email' => $email, 'checkout_started_at' => now()])->save();

        CheckoutStarted::dispatch($cart);
    }

    /**
     * The session's earlier card orders still waiting for the bank give
     * their stock and codes back before a new attempt from the same cart.
     */
    private function abandonEarlierAttempts(Request $request, OrderReservations $reservations): void
    {
        $pending = (array) $request->session()->get(self::PAYMENT_KEY, []);
        $ids = array_filter([(int) ($pending['order'] ?? 0), OrderAccess::latest($request)]);

        foreach (Order::query()->whereKey($ids)->get() as $order) {
            if (ConfirmOrder::awaitsCard($order) && OrderAccess::allows($request, $order)) {
                $reservations->abandon($order);
            }
        }

        $request->session()->forget(self::PAYMENT_KEY);
    }

    /** A card order the gift card or the points paid in full: nothing for the bank. */
    private function settleWithoutCard(Order $order): void
    {
        $payment = new Payment;
        $payment->forceFill([
            'order_id' => $order->getKey(),
            'provider' => 'balance',
            'method' => PaymentMethodType::Card,
            'status' => PaymentStatus::Paid,
            'amount' => 0,
            'refunded_amount' => 0,
            'installments' => 1,
            'paid_at' => now(),
            'raw' => ['checkout' => ['cart_id' => $this->cart->cart()?->getKey()]],
        ])->save();

        app(ConfirmOrder::class)->paid($payment);
    }
}
