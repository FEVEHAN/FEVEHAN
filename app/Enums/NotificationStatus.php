<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Delivery state of a logged notification (notification_log). */
enum NotificationStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Queued = 'queued';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Queued => __('Sırada'),
            self::Sent => __('Gönderildi'),
            self::Failed => __('Gönderilemedi'),
            self::Skipped => __('Atlandı'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Queued => 'info',
            self::Sent => 'success',
            self::Failed => 'danger',
            self::Skipped => 'neutral',
        };
    }
}
