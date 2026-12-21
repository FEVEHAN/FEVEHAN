<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * 1 January at 00:30 (docs/30-operations/50-loyalty.md § 6): the tiers
 * whose year is over are worked out again from the last 12 months' spend.
 */
#[Signature('loyalty:tiers')]
#[Description('Work out again the tiers whose validity ended')]
class LoyaltyTiers extends Command
{
    public function handle(LoyaltyService $loyalty): int
    {
        $changed = $loyalty->renewTiers();

        $this->components->info("Tiers changed: {$changed}.");

        return self::SUCCESS;
    }
}
