<?php

namespace App\Console\Commands;

use App\Domain\Shipping\SyncShipments as Sync;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Every 30 minutes: the carriers' word on the parcels on their way (App\Domain\Shipping). */
#[Signature('shipments:sync')]
#[Description('Ask the connected carriers about the parcels on their way and record what changed')]
class SyncShipments extends Command
{
    public function handle(Sync $sync): int
    {
        $this->components->info('Carrier reports recorded: '.$sync->run().'.');

        return self::SUCCESS;
    }
}
