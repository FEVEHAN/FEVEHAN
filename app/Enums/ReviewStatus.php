<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Moderation state of a review or a product question (decision 0102). */
enum ReviewStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Pending = 'pending';
    case Published = 'published';
    case Rejected = 'rejected';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __ctx('review', 'Onay Bekliyor'),
            self::Published => __('Yayında'),
            self::Rejected => __('Reddedildi'),
            self::Removed => __('Kaldırıldı'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Published => 'success',
            self::Rejected => 'danger',
            self::Removed => 'neutral',
        };
    }
}
