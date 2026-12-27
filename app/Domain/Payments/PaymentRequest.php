<?php

namespace App\Domain\Payments;

use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentMethod;
use App\Models\ProductVariant;

/**
 * One card payment attempt as a gateway opens it. payment is the attempt's
 * own row (its id travels to the provider and comes back with the answer);
 * amount is what the card pays, kuruş, after the gift card and with the
 * instalment interest; cardToken is what the provider's script wrote into
 * payment_token on the checkout form (never a card number). addOn: the one
 * product paid for, when it joins an order that was already paid.
 */
final readonly class PaymentRequest
{
    public function __construct(
        public Payment $payment,
        public Order $order,
        public int $amount,
        public int $installments,
        public string $callbackUrl,
        public string $successUrl,
        public string $failureUrl,
        public string $customerIp,
        public ?string $cardToken = null,
        public ?PaymentMethod $savedCard = null,
        public bool $saveCard = false,
        public ?ProductVariant $addOn = null,
    ) {}
}
