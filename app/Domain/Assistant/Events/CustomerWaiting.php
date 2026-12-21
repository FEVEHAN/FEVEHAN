<?php

namespace App\Domain\Assistant\Events;

use App\Models\AssistantConversation;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer joined the live support queue and waits on the page now. The
 * panel's bell tells the team (App\Listeners\NotifyPanel).
 */
class CustomerWaiting
{
    use Dispatchable;

    public function __construct(public readonly AssistantConversation $conversation) {}
}
