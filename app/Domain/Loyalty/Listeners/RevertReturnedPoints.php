<?php

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\LoyaltyService;
use App\Events\ReturnRefunded;
use App\Models\ReturnItem;

/** A refunded return takes back each line's share of the points (50-loyalty.md § 5). */
class RevertReturnedPoints
{
    public function __construct(private LoyaltyService $loyalty) {}

    public function handle(ReturnRefunded $event): void
    {
        $return = $event->returnRequest;

        $return->items()->with('orderItem')->get()->each(function (ReturnItem $item) use ($return): void {
            if ($item->orderItem !== null) {
                $this->loyalty->revert($item->orderItem, (int) $item->quantity, 'return:'.$return->getKey());
            }
        });
    }
}
