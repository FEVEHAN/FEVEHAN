<?php

namespace App\Console\Commands;

use App\Domain\Marketplace\MarketplaceSync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Every 15 minutes: the marketplaces are told the stock and price that changed (App\Domain\Marketplace). */
#[Signature('marketplace:sync {channel? : Only this marketplace (trendyol, hepsiburada, n11, amazon)}')]
#[Description('Push the changed stock and prices of the listings to the marketplaces')]
class SyncMarketplaces extends Command
{
    public function handle(MarketplaceSync $sync): int
    {
        $result = $sync->run($this->argument('channel'));

        $this->components->info("Pushed: {$result['pushed']}, refused: {$result['failed']}, unchanged: {$result['skipped']}.");

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
