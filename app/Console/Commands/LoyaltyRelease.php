<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily (docs/30-operations/50-loyalty.md § 3): orders delivered more than
 * return_window_days ago without an open return become final; their
 * pending points become available for 12 months, the 12-month spend and
 * the tier follow, the welcome and referral rewards are written.
 */
#[Signature('loyalty:release')]
#[Description('Make the points of final orders (delivered, return window over) available')]
class LoyaltyRelease extends Command
{
    public function handle(LoyaltyService $loyalty): int
    {
        $count = $loyalty->finalizeDue();

        $this->components->info("Final orders: {$count}.");

        return self::SUCCESS;
    }
}
