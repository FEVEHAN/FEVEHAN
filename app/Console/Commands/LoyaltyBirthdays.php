<?php

namespace App\Console\Commands;

use App\Domain\Loyalty\LoyaltyService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Daily at 09:00 (docs/30-operations/50-loyalty.md § 3): members whose
 * birthday it is get the birthday points of their tier, once a year.
 */
#[Signature('loyalty:birthdays')]
#[Description('Give the birthday points to the members whose birthday it is today')]
class LoyaltyBirthdays extends Command
{
    public function handle(LoyaltyService $loyalty): int
    {
        $points = $loyalty->awardBirthdays();

        $this->components->info("Birthday points: {$points}.");

        return self::SUCCESS;
    }
}
