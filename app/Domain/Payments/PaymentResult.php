<?php

namespace App\Domain\Payments;

/**
 * A provider's verified answer for one attempt (payments.id). amount is
 * what the provider says it charged, kuruş, and is checked against the
 * attempt before the order is paid. cardToken: the provider's key for the
 * card when the customer asked to keep it. raw is kept, encrypted, with
 * the payment (never a card number: providers do not send one).
 */
final readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public int $paymentId,
        public bool $successful,
        public int $amount,
        public ?string $reference = null,
        public ?int $installments = null,
        public ?string $cardBrand = null,
        public ?string $cardLast4 = null,
        public ?string $cardToken = null,
        public ?int $cardExpMonth = null,
        public ?int $cardExpYear = null,
        public ?string $failureCode = null,
        public ?string $failureMessage = null,
        public array $raw = [],
    ) {}
}
