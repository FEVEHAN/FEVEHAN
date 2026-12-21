<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily at 00:15 (docs/30-operations/50-loyalty.md § 3): available points
 * past their expires_at lapse; an expire entry keeps the trail.
 */
#[Signature('loyalty:expire')]
#[Description('Expire available points past their expiry date')]
class LoyaltyExpire extends Command
{
    public function handle(LoyaltyService $loyalty): int
    {
        $points = $loyalty->expire();

        $this->components->info("Expired points: {$points}.");

        return self::SUCCESS;
    }
}
