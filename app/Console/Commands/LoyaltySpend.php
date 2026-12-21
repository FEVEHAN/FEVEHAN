<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily at 00:20 (docs/30-operations/50-loyalty.md § 6): the 12-month
 * window moves a day, so the spend on each account is worked out again.
 */
#[Signature('loyalty:spend')]
#[Description('Refresh the 12-month spend kept on each loyalty account')]
class LoyaltySpend extends Command
{
    public function handle(LoyaltyService $loyalty): int
    {
        $count = $loyalty->refreshSpend();

        $this->components->info("Accounts refreshed: {$count}.");

        return self::SUCCESS;
    }
}
