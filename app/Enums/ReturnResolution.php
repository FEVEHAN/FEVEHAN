<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** What the customer asked for in a return. */
enum ReturnResolution: string implements HasLabel
{
    use HasLabelOptions;

    case Refund = 'refund';
    case Exchange = 'exchange';

    public function label(): string
    {
        return match ($this) {
            self::Refund => __('Para İadesi'),
            self::Exchange => __('Değişim'),
        };
    }
}
