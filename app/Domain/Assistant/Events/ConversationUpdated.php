<?php

namespace App\Domain\Assistant\Events;

use App\Models\AssistantConversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Something changed in a live conversation (an agent joined, wrote or
 * closed it). Only the news is broadcast, never the text: the page
 * fetches itself again (js/chat.js). A broadcast server that is down
 * stops nothing (ShouldRescue); the page also asks on its own.
 */
class ConversationUpdated implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(public readonly AssistantConversation $conversation) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->conversation->channel());
    }

    public function broadcastAs(): string
    {
        return 'updated';
    }

    /** @return array{count: int} */
    public function broadcastWith(): array
    {
        return ['count' => count($this->conversation->messages)];
    }
}
