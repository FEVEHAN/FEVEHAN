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

        return [
            'lines' => $this->returnLines($return),
            'refund' => $refund,
            'rows' => $refund ? [
                [__('İade Edilecek Tutar'), money($this->returnAmount($return))],
                [__('Yöntem'), $this->refundMethodText($return)],
            ] : [],
            'next' => match (true) {
                ! $refund => __('Kontrol bitince size e-posta göndeririz.'),
                $return->refund_to === 'store_credit' => __('Kontrol bitince tutarı hediye kartı bakiyenize ekler, size e-posta göndeririz.'),
                default => __('Kontrol bitince ödemenizi, en geç iade bildiriminizden sonraki :days gün içinde iade eder, size e-posta göndeririz.', ['days' => self::REFUND_DAYS]),
            },
        ];
    }
}
