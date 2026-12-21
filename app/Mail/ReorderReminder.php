<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Mum bitmek üzere: yanma süresi ve günlük kullanıma göre, bir kez (İzinli). Otomasyon: OrderDelivered.
 *
 * The month of the order, the size's burn time and today's price; a
 * candle has no refill, so its empty jar comes back for points (Dolum
 * Programı, config loyalty.container).
 *
 * Design system: design-system/emails/reorder-reminder.html (75-emails.md).
 */
class ReorderReminder extends ShopMailable
{
    public function __construct(
        public User $user,
        public OrderItem $orderItem,
    ) {
        $this->locale($user->locale);
    }

    public function subjectLine(): string
    {
        return __(':product Bitmek Üzere mi?', ['product' => $this->orderItem->name]);
    }

    public function preheader(): string
    {
        return __('Tekrar almak ya da doldurmak için tek tık.');
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::userRecipient($this->user)];
    }

    protected function data(): array
    {
        $variant = $this->orderItem->variant;
        $boughtAt = $this->orderItem->order?->placed_at ?? $this->orderItem->created_at;
        $month = $boughtAt !== null ? Str::before(date_text($boughtAt, 'month'), ' ') : null;

        return [
            'name' => (string) $this->orderItem->name,
            'month' => $month,
            'monthSuffix' => $month !== null ? tr_suffix($month) : '',
            'burnTime' => $variant?->burn_time,
            'lines' => $variant !== null
                ? MailLines::fromVariant($variant)
                : MailLines::fromOrderItems([$this->orderItem], fn (): int => 1),
            'containerPoints' => (int) config('loyalty.container'),
        ];
    }
}
