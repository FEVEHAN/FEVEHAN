<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** State of a points entry: waiting for the return window, spendable, used up, lapsed. */
enum PointEntryStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Pending = 'pending';
    case Available = 'available';
    case Spent = 'spent';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Puan Bekliyor'),
            self::Available => __('Kullanılabilir'),
            self::Spent => __('Kullanıldı'),
            self::Expired => __('Süresi Doldu'),
            self::Cancelled => __('İptal Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Available => 'success',
            self::Spent, self::Expired, self::Cancelled => 'neutral',
        };
    }
}
