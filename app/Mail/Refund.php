<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReturn;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * İade tamamlandı, tutar gönderildi. Olay: ReturnRefunded.
 *
 * Design system: design-system/emails/refund.html (75-emails.md).
 */
class Refund extends ShopMailable
{
    use DescribesReturn;

    public function __construct(public ReturnRequest $returnRequest)
    {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('İadeniz Tamamlandı · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return $this->toStoreCredit()
            ? __('Tutar hediye kartı bakiyenize eklendi.')
            : __('Tutar kartınıza iade edildi.');
    }

    /** The refund went to the gift card balance instead of the card. */
    public function toStoreCredit(): bool
    {
        return $this->returnRequest->refund_to === 'store_credit';
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $items = $return->items->filter(fn (ReturnItem $item): bool => $item->orderItem !== null);

        return [
            'intro' => $this->toStoreCredit()
                ? __(':number numaralı iadenizdeki ürünü kontrol ettik; bedelini hediye kartı bakiyenize ekledik.', ['number' => $return->number])
                : __(':number numaralı iadenizdeki ürünü kontrol ettik; bedelini kartınıza iade ettik.', ['number' => $return->number]),
            'rows' => [
                [__('Sipariş Numarası'), $return->order->number],
                ...$items->map(fn (ReturnItem $item): array => [__('İade Edilen Ürün'), static::itemName($item->orderItem)])->values()->all(),
                [__('Tutar'), money($this->returnAmount($return))],
                [__('Yöntem'), $this->refundMethodText($return)],
            ],
        ];
    }
}
