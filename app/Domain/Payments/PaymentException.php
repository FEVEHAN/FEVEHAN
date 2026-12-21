<?php

namespace App\Domain\Payments;

use RuntimeException;

/** The provider refused to open a payment, or could not be reached. The message is for the log, not the customer. */
class PaymentException extends RuntimeException {}
