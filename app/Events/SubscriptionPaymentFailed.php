<?php

namespace App\Events;

use App\Models\Subscription;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The payment of a subscription delivery failed. E-mail: subscription-payment-failed.
 */
class SubscriptionPaymentFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Subscription $subscription,
        public ?string $reason = null,
    ) {}
}
