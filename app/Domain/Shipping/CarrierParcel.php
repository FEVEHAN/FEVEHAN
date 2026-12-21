<?php

namespace App\Domain\Shipping;

/** What a carrier gives back for a new parcel: the tracking number and the barcode to print. */
final readonly class CarrierParcel
{
    public function __construct(
        public string $trackingNumber,
        public string $barcode,
    ) {}
}
