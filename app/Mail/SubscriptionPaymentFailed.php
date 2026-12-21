<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Mail\Mailables\Address;

/**
 * Abonelik ödemesi alınamadı. Olay: SubscriptionPaymentFailed.
 *
 * Design system: design-system/emails/subscription-payment-failed.html (75-emails.md).
 */
class SubscriptionPaymentFailed extends ShopMailable
{
    /** Days to update the card before the subscription pauses. */
    public const GRACE_DAYS = 3;

    public function __construct(
        public Subscription $subscription,
        public ?string $bankResponse = null,
    ) {
        $this->locale($subscription->user->locale);
    }

    public function subjectLine(): string
    {
        return __('Abonelik Ödemeniz Alınamadı');
    }

    public function preheader(): string
    {
        return __('Kartınızı :count gün içinde güncelleyin.', ['count' => self::GRACE_DAYS]);
    }

    protected function data(): array
    {
        $subscription = $this->subscription;
        $product = $subscription->variant->product;

        return [
            'scent' => (string) ($product->scent?->name ?? $product->name),
            'rows' => array_values(array_filter([
                $subscription->paymentMethod !== null ? [__('Kart'), $subscription->paymentMethod->label] : null,
                [__('Tutar'), money($subscription->unit_price * $subscription->quantity)],
                filled($this->bankResponse) ? [__('Banka Yanıtı'), __((string) $this->bankResponse)] : null,
            ])),
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->subscription->user)];
    }
}
