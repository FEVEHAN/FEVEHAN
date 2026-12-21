<?php

namespace App\Console\Commands;

use App\Domain\Seo\IndexNow;
use App\Domain\Seo\PublicAddresses;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('indexnow:submit')]
#[Description('Reports the new and changed public addresses to the search engines (IndexNow)')]
class SubmitIndexNow extends Command
{
    public function handle(IndexNow $indexNow, PublicAddresses $addresses): int
    {
        if (IndexNow::key() === null) {
            $this->components->info('INDEXNOW_KEY yok; IndexNow kapalı.');

            return self::SUCCESS;
        }

        $count = $indexNow->submitChanged($addresses);
        $this->components->info($count.' adres bildirildi.');

        return self::SUCCESS;
    }
}
