<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Enums\PaymentStatus;
use App\Mail\GiftCardReceived;
use App\Mail\GiftCardSent;
use App\Mail\Support\MailText;
use App\Models\GiftCard;
use App\Models\Order;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * A digital gift card reaches its recipient (gift-card-received) on the
 * chosen day, or a few minutes after the payment when no day was chosen.
 * A short text message to the recipient's phone says the card is in their
 * e-mail (the code is not in it), and the buyer hears it arrived
 * (gift-card-sent); neither for a card bought for oneself. Only a paid
 * card goes out; a card the panel issued without an order goes when it
 * has a recipient address.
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

        $card->forceFill(['delivered_at' => now()])->save();

        return $this->send($card);
    }

    /** The first sending: the recipient's e-mail and text message, and the buyer's e-mail. */
    private function send(GiftCard $card): bool
    {
        $order = $card->orderItem?->order;
        $mail = new GiftCardReceived($card);
        $received = $this->notifier->send('gift-card-received', (string) $card->recipient_email, $mail, null, 'gift-card-received:'.$card->id);

        if (! $card->isForBuyer()) {
            $this->notifier->sms('gift-card-received', $card->recipient_phone, $this->smsText($card, (string) $mail->locale), null, 'gift-card-received-sms:'.$card->id);

            if ($order !== null && filled($order->email)) {
                $this->notifier->send('gift-card-sent', $order->email, new GiftCardSent($card), $order->user, 'gift-card-sent:'.$card->id);
            }
        }

        return Notifier::queued($received);
    }

    private function smsText(GiftCard $card, string $locale): string
    {
        $words = [
            'brand' => config('shop.brand'),
            'sender' => MailText::firstName($card->sender_name),
        ];

        return Locales::in($locale, fn (): string => Str::ascii($words['sender'] !== ''
            ? __(':brand: :sender size :amount değerinde bir hediye kartı gönderdi. Kart e-postanızda; görünmüyorsa istenmeyen klasörüne bakın.', $words + ['amount' => money($card->initial_amount)])
            : __(':brand: Size :amount değerinde bir hediye kartı gönderildi. Kart e-postanızda; görünmüyorsa istenmeyen klasörüne bakın.', $words + ['amount' => money($card->initial_amount)])));
    }

    /**
     * The panel's "Yeniden Gönder" (GiftCardResent): gift-card-received to
     * the recipient now, whatever was sent before; a new event key, so it
     * is a second e-mail and not a duplicate of the first. "Şimdi Gönder"
     * (first) sends a card that was still waiting for its day.
     */
    public function resend(GiftCard $card, bool $first = false): bool
    {
        if (! $card->is_active || blank($card->recipient_email)) {
            return false;
        }

        $card->forceFill(['delivered_at' => $card->delivered_at ?? now()])->save();

        if ($first) {
            return $this->send($card);
        }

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
