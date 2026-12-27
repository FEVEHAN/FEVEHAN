<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Havale ödemesi ulaştı, sipariş hazırlanıyor. Olay: OrderPaid (havale/EFT).
 *
 * Design system: design-system/emails/payment-received.html (75-emails.md).
 */
class PaymentReceived extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Ödemeniz Ulaştı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->order->isDigitalOnly()
            ? __('Siparişiniz e-postayla teslim edilir.')
            : __('Siparişinizi hazırlamaya başladık.');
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
            'delivery' => MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to),
            'digital' => $this->order->isDigitalOnly(),
        ];
    }
}
