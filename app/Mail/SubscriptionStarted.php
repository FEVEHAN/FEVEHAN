<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Subscription;
use Illuminate\Mail\Mailables\Address;

/**
 * Dolum aboneliği başladı. Olay: SubscriptionStarted.
 *
 * Design system: design-system/emails/subscription-started.html (75-emails.md).
 */
class SubscriptionStarted extends ShopMailable
{
    public function __construct(public Subscription $subscription)
    {
        $this->locale($subscription->user->locale);
    }

    public function subjectLine(): string
    {
        return __('Aboneliğiniz Başladı · :number', ['number' => $this->subscription->number]);
    }

    public function preheader(): string
    {
        return __('İlk gönderim bugün kargoda; sonraki :date.', ['date' => date_text($this->subscription->next_delivery_at, 'day')]);
    }

    protected function data(): array
    {
        $subscription = $this->subscription;
        $product = $subscription->variant->product;
        $firstOrder = $subscription->orders->last();

        return [
            'scent' => (string) ($product->scent?->name ?? $product->name),
            'lines' => MailLines::fromVariant($subscription->variant, $subscription->quantity),
            'rows' => [
                [__('Abonelik Numarası'), $subscription->number],
                [__('Sıklık'), $subscription->interval_label],
                [__('Tutar'), __(':amount (:percent indirimli)', [
                    'amount' => money($subscription->unit_price * $subscription->quantity),
                    'percent' => percent($subscription->discount),
                ])],
                [__('Kargo'), $firstOrder !== null && $firstOrder->shipping_total > 0 ? money($firstOrder->shipping_total) : __('Ücretsiz')],
                [__('Sonraki Gönderim'), date_text($subscription->next_delivery_at)],
            ],
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->subscription->user)];
    }
}
