<?php

namespace App\Domain\Payments;

/** An answer on the callback address that is not the provider's: a missing or wrong signature, an unknown attempt. */
class InvalidPaymentResponse extends PaymentException {}
