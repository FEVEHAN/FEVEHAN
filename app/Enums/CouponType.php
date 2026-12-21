<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** What a coupon takes off: a percentage, an amount (kuruş) or the shipping fee. */
enum CouponType: string implements HasLabel
{
    use HasLabelOptions;

    case Percent = 'percent';
    case Amount = 'amount';
    case FreeShipping = 'free_shipping';

    public function label(): string
    {
        return match ($this) {
            self::Percent => __('Yüzde İndirim'),
            self::Amount => __('Tutar İndirimi'),
            self::FreeShipping => __('Ücretsiz Kargo'),
        };
    }
}
