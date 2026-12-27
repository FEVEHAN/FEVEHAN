<?php

namespace App\Mail\Concerns;

use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Support\Str;

/** The contracts of a sale, attached to the e-mail that confirms it (order-confirmation, order-updated). */
trait AttachesContracts
{
    /**
     * The pre-information form and the distance sales agreement, filled
     * with the order, or with the one product added to it (Mesafeli
     * Sözleşmeler Yönetmeliği, madde 7: on a durable medium):
     * self-contained HTML files, readable offline and printable, in the
     * mail's language.
     *
     * @return array<int, Attachment>
     */
    protected function contracts(Order $order, ?OrderItem $added = null): array
    {
        return collect(['pre-information' => __('Ön Bilgilendirme Formu'), 'distance-sales' => __('Mesafeli Satış Sözleşmesi')])
            ->map(fn (string $title, string $document): Attachment => Attachment::fromData(
                fn (): string => view('mail.attachments.'.$document, ['order' => $order, 'added' => $added])->render(),
                Str::slug($title).'-'.Str::lower($order->number).'.html',
            )->withMime('text/html'))
            ->values()
            ->all();
    }
}
