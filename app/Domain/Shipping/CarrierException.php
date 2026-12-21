<?php

namespace App\Domain\Shipping;

use RuntimeException;

/** The carrier refused the parcel, could not be reached, or is not connected. */
class CarrierException extends RuntimeException
{
    public static function unknown(string $carrier): self
    {
        return new self("Unknown carrier [{$carrier}].");
    }

    public static function notConnected(string $carrier): self
    {
        return new self(__(':carrier bağlantısı kurulmamış; takip numarasını elle yazın.', ['carrier' => (string) config("shop.carriers.{$carrier}", $carrier)]));
    }
}
