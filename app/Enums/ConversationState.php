<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Who answers a conversation: the assistant, nobody yet (the queue), an agent, or no one any more. */
enum ConversationState: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Ai = 'ai';
    case Queued = 'queued';
    case Agent = 'agent';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Ai => __('Asistanda'),
            self::Queued => __('Sırada'),
            self::Agent => __('Temsilcide'),
            self::Closed => __('Kapatıldı'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Ai => 'neutral',
            self::Queued => 'warning',
            self::Agent => 'success',
            self::Closed => 'neutral',
        };
    }

    /** A person has the conversation, or is about to: the assistant stays silent. */
    public function isLive(): bool
    {
        return $this === self::Queued || $this === self::Agent;
    }
}
