<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesBankTransfer;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Havale bilgileri ve son ödeme tarihi. Olay: OrderPlaced (havale/EFT).
 *
 * Design system: design-system/emails/transfer-instructions.html (75-emails.md).
 */
class TransferInstructions extends ShopMailable
{
    use DescribesBankTransfer;

    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ödemenizi Bekliyoruz · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Havale bilgileri ve son ödeme tarihi.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $amount = money($this->order->payable_amount);

        return [
            'amount' => $amount,
            'deadline' => $this->transferDeadlineText(),
            'bank' => [...$this->bankRows(), [__('Tutar'), $amount]],
            'digital' => $this->order->isDigitalOnly(),
        ];
    }
}
