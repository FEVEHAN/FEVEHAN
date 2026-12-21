<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesBankTransfer;
use App\Mail\Support\MailLines;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Havale son tarihe kadar gelmedi, sipariş otomatik iptal edildi. Olay: OrderCancelled (transfer_expired).
 *
 * Design system: design-system/emails/transfer-cancelled.html (75-emails.md).
 */
class TransferCancelled extends ShopMailable
{
    use DescribesBankTransfer;

    public function __construct(public Order $order)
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
        ];
    }
}
