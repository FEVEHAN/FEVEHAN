<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * The editorial badge of a product card (data.py › badge). The discount,
 * sold-out, pre-order and coming-soon badges are computed
 * (Product::badge_label), never stored.
 */
enum ProductBadge: string implements HasLabel
{
    use HasLabelOptions;

    case Bestseller = 'bestseller';
    case New = 'new';
    case Gift = 'gift';

    public function label(): string
    {
        return match ($this) {
            self::Bestseller => __('Çok Satan'),
            self::New => __('Yeni'),
            self::Gift => __('Hediye İçin'),
        };
    }

    /** The <x-badge> variant (data.py: Çok Satan and Hediye İçin inverse, Yeni accent). */
    public function variant(): string
    {
        return match ($this) {
            self::Bestseller, self::Gift => 'inverse',
            self::New => 'accent',
        };
    }
}
