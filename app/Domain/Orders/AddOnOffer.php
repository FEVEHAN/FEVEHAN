<?php

namespace App\Domain\Orders;

use App\Models\ProductVariant;
use Carbon\CarbonImmutable;

/** The product the confirmation page offers for a paid order (with its product and images), and the moment the offer ends. */
final readonly class AddOnOffer
{
    public function __construct(
        public ProductVariant $variant,
        public CarbonImmutable $until,
    ) {}
}
