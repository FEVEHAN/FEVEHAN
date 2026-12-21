<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Refill subscription state (pages_account › subscription: “Etkin”). */
enum SubscriptionStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Active = 'active';
    case Paused = 'paused';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Etkin'),
            self::Paused => __('Duraklatıldı'),
            self::Cancelled => __('İptal Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Paused => 'warning',
            self::Cancelled => 'neutral',
        };
    }
}
