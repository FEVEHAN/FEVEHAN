<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\Order;
use App\Models\Shipment;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Hediye yolda: alıcıya, ürün ve fiyat olmadan. Olay: OrderShipped (hediye alıcısının adresi varsa).
 * Dijital hediye fişi açıldıysa (GiftReceipts) fiş sayfasının bağlantısı da gider.
 *
 * Design system: design-system/emails/gift-order-shipped.html (75-emails.md).
 */
class GiftOrderShipped extends ShopMailable
{
    public function __construct(
        public Order $order,
        public string $recipientEmail,
        public ?Shipment $shipment = null,
    ) {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Size Bir Hediye Yolda');
    }

    public function preheader(): string
    {
        return __(':sender size bir hediye gönderdi; paket kargoda.', ['sender' => $this->senderName()]);
    }

    /** The buyer's first name as the gift note signs it. */
    public function senderName(): string
    {
        return (string) ($this->order->billing_address['first_name'] ?? $this->order->user?->first_name ?? '');
    }

    protected function data(): array
    {
        $order = $this->order;
        $carrier = $this->shipment?->carrier ?? $order->carrier;
        $tracking = $this->shipment?->tracking_number ?? $order->tracking_number;
        $delivery = MailText::dayRange($order->estimated_delivery_from, $order->estimated_delivery_to);

        return [
            'recipientName' => (string) ($order->shipping_address['first_name'] ?? ''),
            'sender' => $this->senderName(),
            'rows' => array_values(array_filter([
                filled($carrier) ? [__('Kargo Firması'), (string) config('shop.carriers.'.$carrier, $carrier)] : null,
                filled($tracking) ? [__('Takip Numarası'), (string) $tracking] : null,
                filled($delivery) ? [__('Tahmini Teslim'), $delivery] : null,
            ])),
            'trackingUrl' => route('order-tracking', ['order_number' => Str::lower($order->number)]),
            'receiptUrl' => $this->receiptUrl(),
        ];
    }

    /**
     * The gift receipt's page, for the address the buyer gave for the
     * digital receipt (orders.gift_receipt_email) once the receipt is
     * open; any other recipient gets the notice alone.
     */
    public function receiptUrl(): ?string
    {
        $order = $this->order;

        if (blank($order->gift_receipt_email) || Str::lower((string) $order->gift_receipt_email) !== Str::lower($this->recipientEmail)) {
            return null;
        }

        return $order->giftReceiptRecord?->setRelation('order', $order)->viewUrl($order->locale);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->recipientEmail, $this->order->customer_name)];
    }
}
