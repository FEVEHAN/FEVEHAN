<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** The eight scent families (data.py › FAMILIES); the key is the filter value. */
enum ScentFamilyKey: string implements HasLabel
{
    use HasLabelOptions;

    case Woody = 'woody';
    case Floral = 'floral';
    case Fresh = 'fresh';
    case Spicy = 'spicy';
    case Sweet = 'sweet';
    case Citrus = 'citrus';
    case Smoky = 'smoky';
    case Herbal = 'herbal';

    public function label(): string
    {
        return match ($this) {
            self::Woody => __('Odunsu'),
            self::Floral => __('Çiçeksi'),
            self::Fresh => __('Taze'),
            self::Spicy => __('Baharatlı'),
            self::Sweet => __('Tatlı'),
            self::Citrus => __('Narenciye'),
            self::Smoky => __('İsli'),
            self::Herbal => __('Bitkisel'),
        };
    }
}
