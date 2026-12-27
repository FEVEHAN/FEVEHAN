<?php

namespace App\Events;

use App\Models\PaymentRefund;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A refund waits for the team: a bank transfer to make, or a card refund
 * its provider did not send. Panel notification; no e-mail.
 */
class PaymentRefundWaiting
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaymentRefund $refund,
    ) {}
}
