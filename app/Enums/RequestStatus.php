<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Handling state of a form record (contact, corporate quote, KVKK request, other forms). */
enum RequestStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Received = 'received';
    case InProgress = 'in_progress';
    case Answered = 'answered';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Received => __('Alındı'),
            self::InProgress => __('İnceleniyor'),
            self::Answered => __('Yanıtlandı'),
            self::Closed => __('Kapatıldı'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Received => 'warning',
            self::InProgress => 'info',
            self::Answered => 'success',
            self::Closed => 'neutral',
        };
    }
}
