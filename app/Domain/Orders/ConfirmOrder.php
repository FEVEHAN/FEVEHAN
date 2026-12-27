<?php

namespace App\Domain\Orders;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Payments\PaymentResult;
use App\Domain\Subscriptions\StartSubscriptions;
use App\Domain\Tickets\Tickets;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod as PaymentMethodType;
use App\Enums\PaymentStatus;
use App\Events\AccountCreatedFromOrder;
use App\Events\GiftCardPurchased;
use App\Events\OrderPlaced;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use Illuminate\Support\Facades\DB;

/**
 * The order becomes the customer's: "Sipariş Alındı" on its timeline,
 * OrderPlaced (the confirmation e-mail; transfer orders: the IBAN e-mail)
 * and, for an account the order opened, AccountCreatedFromOrder (the
 * password e-mail). Transfer and cash on delivery orders are confirmed
 * when placed; a card order when the bank approves (paid()). The gift
 * receipt asked for at checkout opens here too (GiftReceipts): for a card
 * order with the payment, for cash on delivery when placed; a transfer
 * order's waits for OrderPaid (IssueGiftReceipt). A paid order of gift
 * cards and tickets only closes right here (closeDigital, decision 0169).
 */
class ConfirmOrder
{
    public function __construct(
        private LoyaltyService $loyalty,
        private StartSubscriptions $subscriptions,
        private GiftReceipts $giftReceipts,
        private OrderStatusTransitions $transitions,
    ) {}

    /** Confirms once: a second call (the bank's repeated answer) does nothing. */
    public function placed(Order $order): bool
    {
        $first = DB::transaction(function () use ($order): bool {
            $locked = Order::query()->whereKey($order->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->events()->where('status', 'received')->exists()) {
                return false;
            }

            $locked->events()->create([
                'status' => 'received',
                'note' => null,
                'is_estimate' => false,
                'notify_customer' => true,
                'user_id' => null,
                'happened_at' => $locked->placed_at ?? now(),
            ]);

            return true;
        });

        if (! $first) {
            return false;
        }

        $order->loadMissing('user');
        $this->giftReceipts->issue($order);
        OrderPlaced::dispatch($order);

        if ((bool) $order->getAttribute('account_created') && $order->user !== null && ! $order->user->hasPassword()) {
            AccountCreatedFromOrder::dispatch($order->user, $order);
        }

        return true;
    }

    /**
     * The bank approved a card attempt: the payment and the order are
     * paid, gift cards bought open, the card is kept when asked, the
     * points wait as pending, the cart that placed it empties; an order
     * with nothing to ship is closed. False when the order was cancelled
     * meanwhile: nothing is confirmed.
     */
    public function paid(Payment $payment, ?PaymentResult $result = null): bool
    {
        $order = DB::transaction(function () use ($payment, $result): ?Order {
            $order = Order::query()->whereKey($payment->order_id)->lockForUpdate()->first();

            if ($order === null || $order->status === OrderStatus::Cancelled) {
                return null;
            }

            if (! $order->isPaid()) {
                $order->forceFill([
                    'payment_status' => PaymentStatus::Paid,
                    'status' => $order->status === OrderStatus::PendingPayment ? OrderStatus::Processing : $order->status,
                    'paid_at' => $payment->paid_at ?? now(),
                ])->save();
            }

            $context = is_array($payment->raw) ? ($payment->raw['checkout'] ?? []) : [];

            if ($result?->cardToken !== null && $result->cardExpMonth !== null && $result->cardExpYear !== null && ($context['save_card'] ?? false) && $order->user_id !== null) {
                $this->keepCard($order->user_id, $payment, $result);
            }

            if (isset($context['cart_id'])) {
                $this->emptyCart((int) $context['cart_id']);
            }

            return $order;
        });

        if ($order === null) {
            return false;
        }

        $this->issueGiftCards($order);
        app(Tickets::class)->issue($order);
        app(JarRefills::class)->open($order);
        $this->giftReceipts->issue($order);
        $this->loyalty->earnPending($order);
        $this->subscriptions->fromOrder($order, $this->cardOf($payment, $order));
        $this->placed($order);
        $this->transitions->closeDigital($order);

        return true;
    }

    /** Opens the gift cards the order bought (once paid); the delivery scan sends them on their day. */
    public function issueGiftCards(Order $order): int
    {
        $cards = GiftCard::query()
            ->where('is_active', false)
            ->whereNull('closed_at')
            ->whereNull('delivered_at')
            ->whereIn('order_item_id', $order->items()->select('id'))
            ->get();

        foreach ($cards as $card) {
            $card->forceFill(['is_active' => true])->save();
            GiftCardPurchased::dispatch($card);
        }

        return $cards->count();
    }

    /** The saved card that paid: the one picked, or the one just kept from this payment. */
    private function cardOf(Payment $payment, Order $order): ?PaymentMethod
    {
        if ($payment->payment_method_id !== null) {
            return PaymentMethod::query()->find($payment->payment_method_id);
        }

        $userId = $order->user_id;

        if ($userId === null || blank($payment->card_last4)) {
            return null;
        }

        return PaymentMethod::query()->where('user_id', $userId)->where('last4', $payment->card_last4)->where('brand', $payment->card_brand)->latest('id')->first();
    }

    /** Whether the order is still waiting for its card payment. */
    public static function awaitsCard(Order $order): bool
    {
        return $order->status === OrderStatus::PendingPayment
            && $order->payment_method === PaymentMethodType::Card
            && ! $order->isPaid();
    }

    private function keepCard(int $userId, Payment $payment, PaymentResult $result): void
    {
        if (blank($payment->card_last4) || PaymentMethod::query()->where('user_id', $userId)->where('last4', $payment->card_last4)->where('brand', $payment->card_brand)->exists()) {
            return;
        }

        $method = new PaymentMethod;
        $method->forceFill([
            'user_id' => $userId,
            'provider' => $payment->provider,
            'token' => (string) $result->cardToken,
            'brand' => (string) $payment->card_brand,
            'last4' => (string) $payment->card_last4,
            'exp_month' => (int) $result->cardExpMonth,
            'exp_year' => (int) $result->cardExpYear,
            'is_default' => ! PaymentMethod::query()->where('user_id', $userId)->exists(),
        ])->save();
    }

    private function emptyCart(int $cartId): void
    {
        $cart = Cart::query()->find($cartId);

        if ($cart === null) {
            return;
        }

        CartItem::query()->where('cart_id', $cart->getKey())->delete();
        $cart->forceFill(['coupon_code' => null, 'gift_card_code' => null, 'points' => 0, 'gift_wrap' => false, 'gift_message' => null, 'gift_receipt' => false])->save();
    }
}
