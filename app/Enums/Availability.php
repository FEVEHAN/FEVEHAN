<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a product is in its life (decision 0063): on sale, taking
 * pre-orders until available_at, announced for available_at, or no longer
 * made (the page stays, with alternatives). Sold out is stock, not this.
 */
enum Availability: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Available = 'available';
    case Preorder = 'preorder';
    case Upcoming = 'upcoming';
    case Discontinued = 'discontinued';

    public function label(): string
    {
        return match ($this) {
            self::Available => __('Satışta'),
            self::Preorder => __('Ön Sipariş'),
            self::Upcoming => __('Yakında'),
            self::Discontinued => __('Üretimi Durduruldu'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Preorder => 'info',
            self::Upcoming => 'warning',
            self::Discontinued => 'neutral',
        };
    }

    /** Can be put in the cart (pre-orders are paid now, shipped on the date). */
    public function isPurchasable(): bool
    {
        return in_array($this, [self::Available, self::Preorder], true);
    }
}
