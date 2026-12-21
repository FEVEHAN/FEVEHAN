<?php

namespace App\Console\Commands;

use App\Domain\Assistant\LiveSupport;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('support:close-idle')]
#[Description('Closes live conversations nobody wrote to for a while, and the queue after working hours')]
class CloseIdleConversations extends Command
{
    public function handle(LiveSupport $support): int
    {
        $this->components->info($support->closeIdle().' konuşma kapatıldı.');

        return self::SUCCESS;
    }
}
