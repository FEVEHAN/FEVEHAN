<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\GiftCard;
use Illuminate\Mail\Mailables\Address;

/**
 * Hediye kartı alıcıya ulaştı (gönderene). Olay: GiftCardPurchased.
 *
 * Design system: design-system/emails/gift-card-sent.html (75-emails.md).
 */
class GiftCardSent extends ShopMailable
{
    public function __construct(public GiftCard $giftCard)
    {
        $this->locale($giftCard->orderItem?->order?->locale ?? $giftCard->user?->locale ?? app()->getLocale());
    }

    public function subjectLine(): string
    {
        return __('Hediye Kartınız Gönderildi');
    }

    public function preheader(): string
    {
        return __('Alıcıya e-postayla ulaştı.');
    }

    /** The buyer: the gift card order's address, or the account that bought it. */
    protected function sender(): Address
    {
        $order = $this->giftCard->orderItem?->order;

        return $order !== null ? static::orderRecipient($order) : static::userRecipient($this->giftCard->user);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [$this->sender()];
    }

    protected function data(): array
    {
        $card = $this->giftCard;
        $recipient = trim(MailText::shortName($card->recipient_name).(filled($card->recipient_email) ? ' ('.MailText::maskEmail((string) $card->recipient_email).')' : ''));
        $sentAt = $card->delivered_at ?? $card->deliver_at;

        return [
            'rows' => array_values(array_filter([
                [__('Alıcı'), $recipient],
                [__('Tutar'), money($card->initial_amount)],
                $sentAt !== null ? [__('Gönderim'), MailText::dateTime($sentAt)] : null,
            ])),
            'order' => $card->orderItem?->order,
            'hadDay' => $card->deliver_at !== null,
        ];
    }
}
