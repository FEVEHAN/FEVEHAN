<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesBankTransfer;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Havale hatırlatma: son ödeme gününden bir gün önce. Otomasyon (OrderPlaced, havale).
 *
 * Design system: design-system/emails/transfer-reminder.html (75-emails.md).
 */
class TransferReminder extends ShopMailable
{
    use DescribesBankTransfer;

    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ödemeniz İçin Son 1 Gün · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Son ödeme: :deadline.', ['deadline' => $this->transferDeadlineText()]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        return [
            'amount' => money($this->order->payable_amount),
            'deadline' => $this->transferDeadlineText(),
            'bank' => $this->bankRows(),
        ];
    }
}
