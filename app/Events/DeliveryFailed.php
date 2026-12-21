<?php

namespace App\Events;

use App\Models\Order;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The courier could not deliver; the parcel waits at a branch. E-mail: delivery-failed.
 */
class DeliveryFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?string $branch = null,
        /** The branch's street address, as the carrier sends it. */
        public ?string $branchAddress = null,
        /** The last day the parcel waits at the branch before it comes back to us. */
        public ?CarbonInterface $pickupBy = null,
    ) {}
}
