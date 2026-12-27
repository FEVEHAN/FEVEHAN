<?php

namespace App\Mail;

use App\Enums\ReturnResolution;
use App\Mail\Concerns\DescribesReturn;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * İade paketi ulaştı, kontrol ediliyor. Olay: ReturnArrived.
 *
 * Design system: design-system/emails/return-arrived.html (75-emails.md).
 */
class ReturnArrived extends ShopMailable
{
    use DescribesReturn;

    /** Working days the check of a returned item takes at most. */
    public const INSPECTION_DAYS = 2;

    public function __construct(public ReturnRequest $returnRequest)
    {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('İadeniz Bize Ulaştı · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return __('Kontrol en geç :count iş günü sürer.', ['count' => self::INSPECTION_DAYS]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $refund = $return->resolution !== ReturnResolution::Exchange;
        $to = $refund ? $this->refundDestination($return) : null;

        return [
            'lines' => $this->returnLines($return),
            'rows' => $to !== null && ! $return->isFromGiftReceipt() ? [
                [__('İade Edilecek Tutar'), money($to->total())],
                ...$to->rows(),
            ] : [],
            'next' => match (true) {
                $to === null => __('Kontrol bitince size e-posta göndeririz.'),
                $return->isFromGiftReceipt() => __('Kontrol bitince bedelini hediye kartı olarak bu adrese göndeririz.'),
                $to->storeCredit > 0 => __('Kontrol bitince tutarı hediye kartı bakiyenize ekler, size e-posta göndeririz.'),
                $to->money === 0 => __('Kontrol bitince tutarı siparişte kullandığınız hediye kartına geri yükler, size e-posta göndeririz.'),
                default => __('Kontrol bitince ödemenizi, en geç iade bildiriminizden sonraki :days gün içinde iade eder, size e-posta göndeririz.', ['days' => self::REFUND_DAYS]),
            },
            'detailUrl' => $this->returnUrl($return),
        ];
    }
}
