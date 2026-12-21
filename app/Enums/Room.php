<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** Rooms a scent suits (products.rooms, the room filter, the scent profile). */
enum Room: string implements HasLabel
{
    use HasLabelOptions;

    case Living = 'living';
    case Bedroom = 'bedroom';
    case Bath = 'bath';
    case Kitchen = 'kitchen';
    case Office = 'office';
    case Hall = 'hall';

    public function label(): string
    {
        return match ($this) {
            self::Living => __('Salon'),
            self::Bedroom => __('Yatak Odası'),
            self::Bath => __('Banyo'),
            self::Kitchen => __('Mutfak'),
            self::Office => __('Çalışma Odası'),
            self::Hall => __('Antre'),
        };
    }
}
