<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Mail\Support\SignedLinks;
use App\Models\GiftCard;
use Illuminate\Mail\Mailables\Address;

/**
 * Hediye kartı alıcıya, seçilen gün. Olay: GiftCardPurchased.
 *
 * Design system: design-system/emails/gift-card-received.html (75-emails.md).
 */
class GiftCardReceived extends ShopMailable
{
    public function __construct(public GiftCard $giftCard)
    {
        $this->locale($giftCard->orderItem?->order?->locale ?? app()->getLocale());
    }

    public function subjectLine(): string
    {
        return __(':sender Size Bir Hediye Kartı Gönderdi', ['sender' => MailText::firstName($this->giftCard->sender_name)]);
    }

    public function preheader(): string
    {
        return __(':amount değerinde :brand hediye kartı.', ['amount' => money($this->giftCard->initial_amount), 'brand' => config('shop.brand')]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address((string) $this->giftCard->recipient_email, $this->giftCard->recipient_name)];
    }

    protected function data(): array
    {
        return [
            'sender' => (string) $this->giftCard->sender_name,
            'signature' => MailText::firstName($this->giftCard->sender_name),
            'viewUrl' => SignedLinks::giftCard($this->giftCard),
        ];
    }
}
