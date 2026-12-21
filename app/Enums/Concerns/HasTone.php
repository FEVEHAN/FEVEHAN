<?php

namespace App\Enums\Concerns;

/**
 * Status enums carry a tone (design system: info, success, warning,
 * danger, neutral). The badge component calls the neutral tone "outline"
 * (pages_account.STATUS_BADGE); Filament calls it "gray".
 */
trait HasTone
{
    abstract public function tone(): string;

    /** The <x-badge> variant of the status. */
    public function badgeVariant(): string
    {
        return $this->tone() === 'neutral' ? 'outline' : $this->tone();
    }

    public function getColor(): string
    {
        return $this->tone() === 'neutral' ? 'gray' : $this->tone();
    }
}
