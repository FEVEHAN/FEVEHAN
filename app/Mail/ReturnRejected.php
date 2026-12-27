<?php

namespace App\Mail;

use App\Mail\Concerns\DescribesReturn;
use App\Mail\Support\MailText;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * İade kabul edilmedi (gerekçeli). Olay: ReturnRejected.
 *
 * The reason is the team's own text, written for the customer in the
 * order's language (OrderStatusTransitions::rejectReturn).
 *
 * Design system: design-system/emails/return-rejected.html (75-emails.md).
 */
class ReturnRejected extends ShopMailable
{
    use DescribesReturn;

    /** Working days in which the product goes back to the customer. */
    public const SEND_BACK_DAYS = 3;

    public function __construct(
        public ReturnRequest $returnRequest,
        public ?string $reason = null,
    ) {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('İadeniz Kabul Edilemedi · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return __('Gerekçe ve sonraki adımlar.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $reason = trim((string) ($this->reason ?? $this->returnRequest->reject_reason));

        return [
            'lines' => $this->returnLines($this->returnRequest),
            'detailUrl' => $this->returnUrl($this->returnRequest),
            'reasonText' => $reason !== '' ? MailText::tagged(__('<0>Gerekçe:</0> :reason', ['reason' => $reason]), ['<strong>']) : null,
        ];
    }
}
