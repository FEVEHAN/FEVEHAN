<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Subscription;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;

/**
 * Yaklaşan gönderim, 3 gün önce. Otomasyon: abonelik takvimi.
 *
 * Design system: design-system/emails/subscription-upcoming.html (75-emails.md).
 */
class SubscriptionUpcoming extends ShopMailable
{
    /** Days before a delivery the notice goes out. */
    public const NOTICE_DAYS = 3;

    public function __construct(public Subscription $subscription)
    {
        $this->locale($subscription->user->locale);
    }

    public function subjectLine(): string
    {
        return __('Sonraki Gönderiminiz :count Gün Sonra', ['count' => self::NOTICE_DAYS]);
    }

    public function preheader(): string
    {
        return __('Atlamak ya da değiştirmek için son gün :date.', ['date' => date_text($this->lastChangeDay(), 'day')]);
    }

    /** The last day to skip or change: the day before the delivery is prepared. */
    public function lastChangeDay(): CarbonInterface
    {
        return $this->subscription->next_delivery_at->copy()->subDay();
    }

    protected function data(): array
    {
        $subscription = $this->subscription;
        $product = $subscription->variant->product;
        $deadline = $this->lastChangeDay()->copy()->endOfDay();
        $deliveryDay = date_text($subscription->next_delivery_at, 'day');

        return [
            'scent' => (string) ($product->scent?->name ?? $product->name),
            'deliveryDay' => $deliveryDay,
            'deliveryDaySuffix' => tr_suffix($deliveryDay, 'locative'),
            'deadline' => date_text($deadline, 'day').', '.time_text($deadline),
            'lines' => MailLines::fromVariant($subscription->variant, $subscription->quantity),
            'rows' => array_values(array_filter([
                [__('Tutar'), money($subscription->unit_price * $subscription->quantity)],
                $subscription->paymentMethod !== null ? [__('Ödeme Yöntemi'), $subscription->paymentMethod->label] : null,
                $subscription->address !== null ? [__('Adres'), $this->addressLabel()] : null,
            ])),
        ];
    }

    /** "Ev · Kadıköy / İstanbul": the address's name and its district. */
    private function addressLabel(): string
    {
        $address = $this->subscription->address;
        $area = $address->lines()[1];

        return filled($address->title) ? __($address->title).' · '.$area : $area;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->subscription->user)];
    }
}
