<?php

namespace App\Mail;

use App\Domain\Orders\RefundDestination;
use App\Mail\Concerns\DescribesBankTransfer;
use App\Mail\Support\MailLines;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Havale son tarihe kadar gelmedi, sipariş otomatik iptal edildi. Olay: OrderCancelled (transfer_expired).
 * What a gift card or points had paid is back at once.
 *
 * Design system: design-system/emails/transfer-cancelled.html (75-emails.md).
 */
class TransferCancelled extends ShopMailable
{
    use DescribesBankTransfer;

    /** @param  array{money: int, gift_card: int, kept: int}|null  $refund  what went back (OrderCancelled event) */
    public function __construct(public Order $order, public ?array $refund = null)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz İptal Edildi · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Havale ödemesi son tarihe kadar ulaşmadı.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'deadline' => $this->transferDeadlineText(),
            'lines' => MailLines::fromOrderItems($this->order->items),
            'notes' => array_values(array_filter([
                ...(new RefundDestination($this->order, giftCard: $this->refund['gift_card'] ?? 0))->notes(),
                static::pointsBackText($this->order, (int) $this->order->points_used),
            ])),
        ];
    }
}
