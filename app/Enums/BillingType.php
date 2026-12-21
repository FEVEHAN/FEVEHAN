<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** Invoice to a person (T.C. kimlik no.) or to a company (tax number). */
enum BillingType: string implements HasLabel
{
    use HasLabelOptions;

    case Individual = 'individual';
    case Corporate = 'corporate';

    public function label(): string
    {
        return match ($this) {
            self::Individual => __('Bireysel'),
            self::Corporate => __('Kurumsal'),
        };
    }
}
