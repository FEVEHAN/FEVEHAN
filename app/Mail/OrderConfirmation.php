<?php

namespace App\Mail;

use App\Mail\Concerns\AttachesContracts;
use App\Mail\Support\MailLines;
use App\Mail\Support\MailText;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;

/**
 * Sipariş onayı (kartla ödenen ya da kapıda ödemeli sipariş). Olay: OrderPlaced.
 * Kargosuz sipariş (hediye kartı, bilet): e-postayla teslim ve fatura adresi yazar.
 *
 * Design system: design-system/emails/order-confirmation.html (75-emails.md).
 */
class OrderConfirmation extends ShopMailable
{
    use AttachesContracts;

    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Alındı · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return $this->order->isDigitalOnly()
            ? __('Siparişinizi aldık; e-postayla teslim edilir.')
            : __('Siparişinizi aldık, hazırlamaya başladık.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    /** @return array<int, Attachment> */
    public function attachments(): array
    {
        return $this->contracts($this->order);
    }

    protected function data(): array
    {
        return [
            'firstName' => static::orderFirstName($this->order),
            'delivery' => MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to),
            'lines' => MailLines::fromOrderItems($this->order->items),
            'payment' => static::paymentText($this->order),
            'shop' => $this->order->pickupShop(),
            'digital' => $this->order->isDigitalOnly(),
        ];
    }
}
