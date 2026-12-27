<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Mail\Support\SignedLinks;
use App\Models\GiftCard;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Hediye kartı alıcıya, seçilen gün. Olay: GiftCardPurchased.
 *
 * A card bought for oneself says it is ready instead of who sent it.
 *
 * Design system: design-system/emails/gift-card-received.html (75-emails.md).
 */
class GiftCardReceived extends ShopMailable
{
    public function __construct(public GiftCard $giftCard)
    {
        $this->locale($giftCard->orderItem?->order?->locale ?? self::recipientLocale($giftCard) ?? app()->getLocale());
    }

    /** A card issued in the panel has no order: the language of the recipient's own account, when the address has one. */
    private static function recipientLocale(GiftCard $giftCard): ?string
    {
        return filled($giftCard->recipient_email)
            ? User::query()->whereRaw('lower(email) = ?', [Str::lower((string) $giftCard->recipient_email)])->value('locale')
            : null;
    }

    public function subjectLine(): string
    {
        $sender = MailText::firstName($this->giftCard->sender_name);

        return match (true) {
            $this->giftCard->isForBuyer() => __('Hediye Kartınız Hazır'),
            $sender === '' => __('Size Bir Hediye Kartı Var'),
            default => __(':sender Size Bir Hediye Kartı Gönderdi', ['sender' => $sender]),
        };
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
            'forBuyer' => $this->giftCard->isForBuyer(),
            'sender' => (string) $this->giftCard->sender_name,
            'signature' => MailText::firstName($this->giftCard->sender_name),
            'viewUrl' => SignedLinks::giftCard($this->giftCard),
        ];
    }
}
