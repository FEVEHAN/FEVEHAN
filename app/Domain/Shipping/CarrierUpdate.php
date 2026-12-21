<?php

namespace App\Domain\Shipping;

use Carbon\CarbonInterface;

/**
 * One thing a carrier reports about a parcel. kind: in_transit,
 * out_for_delivery, delayed, failed or delivered; the details are those of
 * OrderStatusTransitions::reportCarrier().
 */
final readonly class CarrierUpdate
{
    /**
     * @param  'in_transit'|'out_for_delivery'|'delayed'|'failed'|'delivered'  $kind
     * @param  array<string, mixed>  $details
     */
    public function __construct(
        public string $kind,
        public CarbonInterface $at,
        public array $details = [],
    ) {}
}
