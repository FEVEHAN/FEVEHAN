<?php

namespace App\Domain\Loyalty;

use RuntimeException;

/** A points rule refused the step (not enough points, below the minimum); the message is for the customer. */
class LoyaltyException extends RuntimeException
{
    public static function notEnoughPoints(): self
    {
        return new self(__('Puan bakiyeniz bu sipariş için yetmiyor.'));
    }
}
