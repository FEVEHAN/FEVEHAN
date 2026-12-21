<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a newsletter stands: only a draft can be edited or deleted. */
enum NewsletterStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Sending = 'sending';
    case Sent = 'sent';
    case Stopped = 'stopped';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Taslak'),
            self::Scheduled => __('Planlandı'),
            self::Sending => __('Gönderiliyor'),
            self::Sent => __('Gönderildi'),
            self::Stopped => __('Durduruldu'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'neutral',
            self::Scheduled => 'info',
            self::Sending => 'warning',
            self::Sent => 'success',
            self::Stopped => 'danger',
        };
    }
}
