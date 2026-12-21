<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Mail\Support\MailText;
use App\Models\Order;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Str;

/**
 * Sipariş onayı (kartla ödenen ya da kapıda ödemeli sipariş). Olay: OrderPlaced.
 *
 * Design system: design-system/emails/order-confirmation.html (75-emails.md).
 */
class OrderConfirmation extends ShopMailable
{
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
        return __('Siparişinizi aldık, hazırlamaya başladık.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    /**
     * The pre-information form and the distance sales agreement, filled
     * with the order (Mesafeli Sözleşmeler Yönetmeliği, madde 7: on a
     * durable medium): self-contained HTML files, readable offline and
     * printable, in the mail's language.
     *
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return collect(['pre-information' => __('Ön Bilgilendirme Formu'), 'distance-sales' => __('Mesafeli Satış Sözleşmesi')])
            ->map(fn (string $title, string $document): Attachment => Attachment::fromData(
                fn (): string => view('mail.attachments.'.$document, ['order' => $this->order])->render(),
                Str::slug($title).'-'.Str::lower($this->order->number).'.html',
            )->withMime('text/html'))
            ->values()
            ->all();
    }

    protected function data(): array
    {
        return [
            'firstName' => static::orderFirstName($this->order),
            'delivery' => MailText::dayRange($this->order->estimated_delivery_from, $this->order->estimated_delivery_to),
            'lines' => MailLines::fromOrderItems($this->order->items),
            'payment' => static::paymentText($this->order),
            'shop' => $this->order->pickupShop(),
        ];
    }
}
