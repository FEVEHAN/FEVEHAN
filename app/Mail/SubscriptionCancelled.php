<?php

namespace App\Mail;

use App\Models\Subscription;
use Illuminate\Mail\Mailables\Address;

/**
 * Abonelik iptal edildi. Olay: SubscriptionCancelled.
 *
 * Design system: design-system/emails/subscription-cancelled.html (75-emails.md).
 */
class SubscriptionCancelled extends ShopMailable
{
    public function __construct(public Subscription $subscription)
    {
        $this->locale($subscription->user->locale);
    }

    public function subjectLine(): string
    {
        return __('Aboneliğiniz İptal Edildi · :number', ['number' => $this->subscription->number]);
    }

    public function preheader(): string
    {
        return __('Sonraki gönderimler yapılmayacak.');
    }

    protected function data(): array
    {
        $subscription = $this->subscription;
        $product = $subscription->variant->product;
        $lastOrder = $subscription->orders->first();
        $lastDelivery = match (true) {
            $lastOrder?->delivered_at !== null => __(':date (teslim edildi)', ['date' => date_text($lastOrder->delivered_at)]),
            $lastOrder?->shipped_at !== null => __(':date (kargoda)', ['date' => date_text($lastOrder->shipped_at)]),
            $lastOrder?->placed_at !== null => date_text($lastOrder->placed_at),
            default => null,
        };

        return [
            'scent' => (string) ($product->scent?->name ?? $product->name),
            'product' => $product,
            'rows' => array_values(array_filter([
                [__('İptal Tarihi'), date_text($subscription->cancelled_at ?? now())],
                $lastDelivery !== null ? [__('Son Gönderim'), $lastDelivery] : null,
            ])),
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->subscription->user)];
    }
}
