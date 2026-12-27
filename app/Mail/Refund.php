<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReturn;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * İade tamamlandı, tutar gönderiliyor. Olay: ReturnRefunded.
 *
 * A gift's recipient gets the balance as a gift card by its own e-mail
 * (gift-card-received); this one names no amount to them. When the order
 * was given back in full before, it says that nothing more is paid.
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
        $to = $this->refundDestination($this->returnRequest);

        return match (true) {
            $to->total() === 0 => __('Ürününüz bize ulaştı, iadeniz tamamlandı.'),
            $this->returnRequest->isFromGiftReceipt() => __('Bedelini hediye kartı olarak gönderiyoruz.'),
            $to->storeCredit > 0 => __('Tutar hediye kartı bakiyenize eklendi.'),
            $to->money === 0 => __('Tutar hediye kartınıza geri yüklendi.'),
            default => __('Para iadenizi başlattık.'),
        };
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $to = $this->refundDestination($return);
        $nothing = $to->total() === 0;
        $gift = $return->isFromGiftReceipt();
        $returned = $return->items
            ->filter(fn (ReturnItem $item): bool => $item->orderItem !== null)
            ->map(fn (ReturnItem $item): array => [__('İade Edilen Ürün'), static::itemName($item->orderItem)])
            ->values()
            ->all();

        return [
            'intro' => match (true) {
                $nothing => __(':number numaralı iadenizi kontrol ettik ve onayladık.', ['number' => $return->number]),
                $gift => __(':number numaralı iadenizi kontrol ettik ve onayladık. Bedelini hediye kartı olarak bu adrese ayrı bir e-postayla gönderiyoruz.', ['number' => $return->number]),
                $to->storeCredit > 0 => __(':number numaralı iadenizdeki ürünü kontrol ettik; bedelini hediye kartı bakiyenize ekledik.', ['number' => $return->number]),
                default => __(':number numaralı iadenizi kontrol ettik ve onayladık.', ['number' => $return->number]),
            },
            'rows' => $gift ? [[__('İade Numarası'), $return->number], ...$returned] : [
                [__('Sipariş Numarası'), $return->order->number],
                ...$returned,
                ...($nothing ? [] : [[__('Tutar'), money($to->total())]]),
                ...$to->rows(),
            ],
            'notes' => $nothing ? [__('Siparişin tutarı daha önce iade edildi; bu iade için ayrıca ödeme yapılmaz.')] : $to->notes(),
            'detailUrl' => $this->returnUrl($return),
        ];
    }
}
