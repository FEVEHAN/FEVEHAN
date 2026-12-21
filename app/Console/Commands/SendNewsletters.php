<?php

namespace App\Console\Commands;

use App\Domain\Newsletter\Newsletters;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Starts the newsletters planned in the panel when their time comes (every minute). */
#[Signature('newsletters:send')]
#[Description('Zamanı gelen planlı bültenleri göndermeye başlar')]
class SendNewsletters extends Command
{
    public function handle(Newsletters $newsletters): int
    {
        $this->info($newsletters->sendDue().' bülten başlatıldı.');

        return self::SUCCESS;
    }
}
