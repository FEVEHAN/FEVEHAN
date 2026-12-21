<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\PaymentStatus;
use App\Mail\GiftCardReceived;
use App\Mail\GiftCardSent;
use App\Models\GiftCard;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;

/**
 * A digital gift card reaches its recipient (gift-card-received) on the
 * chosen day, or a few minutes after the payment when no day was chosen;
 * then the buyer hears it arrived (gift-card-sent: "seçtiğiniz tarihte
 * alıcıya e-postayla ulaştı"). Only a paid card goes out; a card the
 * panel issued without an order goes when it has a recipient address.
 * delivered_at marks it done; the event keys keep each e-mail single
 * even when the payment, the purchase event and the scan all ask.
 */
class GiftCardDelivery
{
    public function __construct(
        private AutomationSettings $settings,
        private Notifier $notifier,
    ) {}

    /** The order's cards that are due now (OrderPlaced paid by card, OrderPaid, GiftCardPurchased). */
    public function forOrder(Order $order): int
    {
        $itemIds = $order->items()->pluck('id');

        if ($itemIds->isEmpty()) {
            return 0;
        }

        return $this->deliverAll(GiftCard::query()->whereIn('order_item_id', $itemIds));
    }

    /** The scan (every 5 minutes): every card whose day has come. */
    public function deliverDue(): int
    {
        return $this->deliverAll(GiftCard::query());
    }

    public function deliver(GiftCard $card): bool
    {
        if (! $this->settings->enabled('gift_card') || ! $this->isDue($card)) {
            return false;
        }

        $order = $card->orderItem?->order;

        $card->forceFill(['delivered_at' => now()])->save();

        $received = $this->notifier->send('gift-card-received', (string) $card->recipient_email, new GiftCardReceived($card), null, 'gift-card-received:'.$card->id);

        if ($order !== null && filled($order->email)) {
            $this->notifier->send('gift-card-sent', $order->email, new GiftCardSent($card), $order->user, 'gift-card-sent:'.$card->id);
        }

        return Notifier::queued($received);
    }

    /**
     * The panel's "Yeniden Gönder" (GiftCardResent): gift-card-received to
     * the recipient now, whatever was sent before; a new event key, so it
     * is a second e-mail and not a duplicate of the first.
     */
    public function resend(GiftCard $card): bool
    {
        if (! $card->is_active || blank($card->recipient_email)) {
            return false;
        }

        $card->forceFill(['delivered_at' => $card->delivered_at ?? now()])->save();

        $sent = $this->notifier->send(
            'gift-card-received',
            (string) $card->recipient_email,
            new GiftCardReceived($card),
            null,
            'gift-card-received:'.$card->id.':resent:'.now()->format('YmdHis'),
        );

        return Notifier::queued($sent);
    }

    /** @param  Builder<GiftCard>  $query */
    private function deliverAll(Builder $query): int
    {
        if (! $this->settings->enabled('gift_card')) {
            return 0;
        }

        $sent = 0;

        $query->with(['orderItem.order.user'])
            ->where('is_active', true)
            ->whereNull('delivered_at')
            ->whereNotNull('recipient_email')
            ->where(fn (Builder $query) => $query->whereNull('deliver_at')->orWhere('deliver_at', '<=', now()))
            ->chunkById(100, function ($cards) use (&$sent): void {
                foreach ($cards as $card) {
                    $sent += (int) $this->deliver($card);
                }
            });

        return $sent;
    }

    private function isDue(GiftCard $card): bool
    {
        if (! $card->is_active || $card->delivered_at !== null || blank($card->recipient_email)) {
            return false;
        }

        if ($card->deliver_at !== null && $card->deliver_at->isFuture()) {
            return false;
        }

        if ($card->order_item_id === null) {
            return true;
        }

        $order = $card->orderItem?->order;

        return $order !== null
            && ($order->paid_at !== null || $order->payment_status === PaymentStatus::Paid);
    }
}
