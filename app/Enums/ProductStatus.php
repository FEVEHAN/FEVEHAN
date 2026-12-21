<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Editorial state of a product: only active products are on the storefront. */
enum ProductStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Draft = 'draft';
    case Active = 'active';
    case Archived = 'archived';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Taslak'),
            self::Active => __('Yayında'),
            self::Archived => __('Arşivlendi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Draft => 'warning',
            self::Active => 'success',
            self::Archived => 'neutral',
        };
    }
}
