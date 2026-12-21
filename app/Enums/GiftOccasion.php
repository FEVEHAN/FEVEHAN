<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** Occasions a product is a good gift for (products.occasions, the list filter occasion[]). */
enum GiftOccasion: string implements HasLabel
{
    use HasLabelOptions;

    case NewHome = 'new_home';
    case NewYear = 'new_year';
    case Birthday = 'birthday';
    case Valentines = 'valentines';
    case MothersDay = 'mothers_day';
    case ThankYou = 'thank_you';

    public function label(): string
    {
        return match ($this) {
            self::NewHome => __('Yeni ev'),
            self::NewYear => __('Yılbaşı'),
            self::Birthday => __('Doğum günü'),
            self::Valentines => __('Sevgililer Günü'),
            self::MothersDay => __('Anneler Günü'),
            self::ThankYou => __('Teşekkür'),
        };
    }
}
