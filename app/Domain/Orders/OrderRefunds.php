<?php

namespace App\Domain\Orders;

use App\Domain\Payments\PaymentRefunds;
use App\Domain\Returns\ReturnWindow;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Models\GiftCard;
use App\Models\GiftCardTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\ReturnRequest;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * What an order can still give back, and giving it back (kuruş). The money
 * of an order comes from two places: the payments (card, transfer, cash at
 * the door) and the gift card it was paid with. An amount goes back the way
 * it came: to the payments first, the newest first; what is above them to
 * the gift card (gift card terms § 6). A product added later (OrderAddOns)
 * was paid on its own and goes back to that payment. What a return already
 * gave as a new gift card balance is settled and is not paid back a second
 * time.
 *
 * Every refund, a return's, a cancellation's or one the team makes by
 * hand, goes through here, so the figures of the panel, the pages and the
 * e-mails are one calculation.
 */
class OrderRefunds
{
    public function __construct(private PaymentRefunds $paymentRefunds) {}

    /** What is left on the payments: the captured money less what was refunded to them. */
    public function moneyLeft(Order $order): int
    {
        $payments = $order->payments()->where('status', '!=', PaymentStatus::Failed->value)->get();

        $captured = (int) $payments
            ->filter(fn (Payment $payment): bool => in_array($payment->status, [PaymentStatus::Paid, PaymentStatus::PartiallyRefunded, PaymentStatus::Refunded], true))
            ->sum('amount');

        if ($captured === 0 && $order->isPaid()) {
            $captured = $order->payable_amount;
        }

        return max(0, $captured - (int) $payments->sum('refunded_amount'));
    }

    /**
     * What the order paid with gift cards and has not been given back to
     * them yet (each card's own net; a balance a return issued as a new
     * card is not a spend).
     */
    public function giftCardSpendLeft(Order $order): int
    {
        return (int) $order->giftCardTransactions()->get()->groupBy('gift_card_id')
            ->sum(fn ($transactions): int => max(0, -1 * (int) $transactions->sum('amount')));
    }

    /** What returns gave as a new gift card balance (refund_to = store_credit). */
    public function storeCreditGiven(Order $order): int
    {
        return (int) $order->returns()
            ->where('status', ReturnStatus::Refunded->value)
            ->where('refund_to', 'store_credit')
            ->sum('refund_amount');
    }

    /** What is left on the payments of products added later (OrderAddOns). */
    public function addOnMoneyLeft(Order $order): int
    {
        return (int) $order->payments()
            ->whereNotNull('added_variant_id')
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])
            ->get()
            ->sum(fn (Payment $payment): int => $payment->amount - $payment->refunded_amount);
    }

    /**
     * What went back so far: to the payments, and to the gift cards the
     * order was paid with. A payment the bank approved for nothing and that
     * went straight back (CardPayment) is no part of what the order gave;
     * sentBack: counted too, for all the customer got back.
     *
     * @return array{money: int, gift_card: int}
     */
    public function givenBack(Order $order, bool $sentBack = false): array
    {
        return [
            'money' => (int) $order->payments()->get()
                ->reject(fn (Payment $payment): bool => ! $sentBack && $payment->wasSentBack())
                ->sum('refunded_amount'),
            'gift_card' => (int) $order->giftCardTransactions()->get()->groupBy('gift_card_id')
                ->filter(fn ($transactions): bool => (int) $transactions->min('amount') < 0)
                ->sum(fn ($transactions): int => (int) $transactions->where('amount', '>', 0)->sum('amount')),
        ];
    }

    /** All the order can still give back: the payments and the gift card spend, less the balances already given. */
    public function returnable(Order $order): int
    {
        return max(0, $this->moneyLeft($order) + $this->giftCardSpendLeft($order) - $this->storeCreditGiven($order));
    }

    /**
     * Where an amount goes: the part to the payments, the part above them
     * to the gift card. The payment of a product added later is asked for
     * the rest of the order only when nothing else is left.
     *
     * @param  int  $added  the part of the amount a product added later was paid with
     * @return array{money: int, gift_card: int}
     */
    public function split(Order $order, int $amount, int $added = 0): array
    {
        $amount = max(0, $amount);
        $moneyLeft = $this->moneyLeft($order);
        $addOnLeft = min($moneyLeft, $this->addOnMoneyLeft($order));
        $toAddOn = min($added, $amount, $addOnLeft);
        $money = $toAddOn + min($amount - $toAddOn, $moneyLeft - $addOnLeft);
        $giftCard = min($amount - $money, $this->giftCardSpendLeft($order));

        return ['money' => $money + min($amount - $money - $giftCard, $addOnLeft - $toAddOn), 'gift_card' => $giftCard];
    }

    /**
     * Gives the amount back the way it came and sets the order's payment
     * state. Returns where it went.
     *
     * @param  array<string, string>  $note  the gift card movement's note by language
     * @param  ReturnRequest|null  $return  the return the money is for
     * @param  int  $added  the part of it a product added later was paid with
     * @return array{money: int, gift_card: int}
     */
    public function payBack(Order $order, int $amount, array $note, ?ReturnRequest $return = null, int $added = 0): array
    {
        return DB::transaction(function () use ($order, $amount, $note, $return, $added): array {
            $split = $this->split($order, $amount, $added);

            $this->refundPayments($order, $split['money'], $return, $added);
            $this->restoreGiftCardSpend($order, $split['gift_card'], $note);
            $this->settle($order);

            return $split;
        });
    }

    /**
     * Spreads an amount over the captured payments, the newest first; each
     * part is a refund of its own that is sent to its provider, or waits
     * for the team's transfer (PaymentRefunds). A product added later goes
     * back to the payment it had, the rest to the order's own first.
     *
     * @param  int  $added  the part of the amount a product added later was paid with
     */
    public function refundPayments(Order $order, int $amount, ?ReturnRequest $return = null, int $added = 0): void
    {
        $payments = $order->payments()
            ->whereIn('status', [PaymentStatus::Paid->value, PaymentStatus::PartiallyRefunded->value])
            ->latest('id')
            ->get();

        if ($amount > 0 && $payments->isEmpty() && $order->isPaid()) {
            $payments->push($this->unrecordedPayment($order));
        }

        foreach ($this->shares($payments, $amount, $added) as $id => $take) {
            $payment = $payments->find($id);
            $refunded = $payment->refunded_amount + $take;
            $payment->forceFill([
                'refunded_amount' => $refunded,
                'status' => $refunded >= $payment->amount ? PaymentStatus::Refunded : PaymentStatus::PartiallyRefunded,
            ])->save();
            $this->paymentRefunds->open($payment, $take, $return);
        }
    }

    /**
     * What each payment gives back of an amount.
     *
     * @param  EloquentCollection<int, Payment>  $payments
     * @return array<int, int> payment id => kuruş
     */
    private function shares(EloquentCollection $payments, int $amount, int $added): array
    {
        $shares = [];
        [$addOns, $own] = $payments->partition(fn (Payment $payment): bool => $payment->isAddOn());

        foreach ([[$addOns, min($added, $amount)], [$own, $amount], [$addOns, $amount]] as [$from, $limit]) {
            foreach ($from as $payment) {
                $id = (int) $payment->getKey();
                $take = min($limit, $amount, $payment->amount - $payment->refunded_amount - ($shares[$id] ?? 0));

                if ($take > 0) {
                    $shares[$id] = ($shares[$id] ?? 0) + $take;
                    $limit -= $take;
                    $amount -= $take;
                }
            }
        }

        return $shares;
    }

    /** A paid order without a payment row (moneyLeft counts it as paid in full): the row it lacks, so its refund has a record. */
    private function unrecordedPayment(Order $order): Payment
    {
        return $order->payments()->create([
            'provider' => 'manual',
            'method' => $order->payment_method,
            'status' => PaymentStatus::Paid,
            'amount' => $order->payable_amount,
            'refunded_amount' => 0,
            'paid_at' => $order->paid_at ?? $order->placed_at,
        ]);
    }

    /**
     * Loads a part of the order's gift card spend back onto the card it
     * came from, at most what is still spent (so a second call, which reads
     * the same net, cannot load it twice). A card whose time is over, or
     * nearly, can be spent for a while again (gift card terms § 6).
     * Returns what was loaded.
     *
     * @param  array<string, string>  $note  the movement's note by language
     */
    public function restoreGiftCardSpend(Order $order, int $amount, array $note): int
    {
        return DB::transaction(function () use ($order, $amount, $note): int {
            $left = max(0, $amount);

            foreach ($order->giftCardTransactions()->get()->groupBy('gift_card_id') as $giftCardId => $transactions) {
                $give = min($left, max(0, -1 * (int) $transactions->sum('amount')));
                $card = $give > 0 ? GiftCard::query()->whereKey($giftCardId)->lockForUpdate()->first() : null;

                if ($card === null) {
                    continue;
                }

                $card->forceFill(['balance' => $card->balance + $give, 'expires_at' => $this->usableUntil($card)])->save();
                GiftCardTransaction::query()->create([
                    'gift_card_id' => $card->getKey(),
                    'order_id' => $order->getKey(),
                    'amount' => $give,
                    'balance_after' => $card->balance,
                    'note' => $note,
                ]);
                $left -= $give;
            }

            return max(0, $amount) - $left;
        });
    }

    private function usableUntil(GiftCard $card): CarbonInterface
    {
        $floor = today()->addDays((int) config('shop.gift_card.refund_grace_days', 30));

        return $card->expires_at->lessThan($floor) ? $floor : $card->expires_at;
    }

    /** The order's payment state after money moved: all given back, or a part of it. */
    public function settle(Order $order): void
    {
        $order->forceFill([
            'payment_status' => $this->returnable($order) > 0 ? PaymentStatus::PartiallyRefunded : PaymentStatus::Refunded,
        ])->save();
    }

    /**
     * What a cancelled order does not give back: the price of the gift
     * cards it bought that somebody has already spent from. Such a card is
     * not refunded, it stays open with what is left on it (gift card
     * terms § 8).
     */
    public function spentCardsPrice(Order $order): int
    {
        $spent = GiftCard::query()
            ->whereIn('order_item_id', $order->items()->select('id'))
            ->whereNull('closed_at')
            ->whereColumn('balance', '<', 'initial_amount')
            ->get()
            ->countBy('order_item_id');

        if ($spent->isEmpty()) {
            return 0;
        }

        $window = new ReturnWindow($order->load('items.product'));

        return (int) $order->items->sum(fn (OrderItem $item): int => $window->lineRefund($item, (int) $spent->get($item->getKey(), 0)));
    }

    /**
     * The part of the kept price that was paid with a gift card: what the
     * payments do not cover stays spent on that card.
     */
    public function keptOnGiftCards(Order $order): int
    {
        $kept = $this->spentCardsPrice($order);

        return $kept === 0 ? 0 : max(0, $kept - $this->moneyLeft($order));
    }
}
