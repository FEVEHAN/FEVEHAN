<?php

namespace App\Domain\Assistant\Events;

use App\Models\AssistantConversation;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/** “Selin yazıyor”: shown for a few seconds under the thread (js/chat.js). */
class AgentTyping implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(public readonly AssistantConversation $conversation, public readonly string $label) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->conversation->channel());
    }

    public function broadcastAs(): string
    {
        return 'typing';
    }

    /** @return array{label: string} */
    public function broadcastWith(): array
    {
        return ['label' => $this->label];
    }
}
