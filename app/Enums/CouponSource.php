<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Where a coupon came from; the coupon card shows it above the code
 * (pages_account › COUPON_TERMS). A coupon may override the line with its
 * own source_label (“Gümüş Üyelik”, “Kış Kampanyası”).
 */
enum CouponSource: string implements HasLabel
{
    use HasLabelOptions;

    case Welcome = 'welcome';
    case Birthday = 'birthday';
    case Review = 'review';
    case Campaign = 'campaign';
    case Referral = 'referral';
    case Tier = 'tier';
    case Newsletter = 'newsletter';
    case Set = 'set';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Welcome => __('Hoş Geldin Hediyesi'),
            self::Birthday => __('Doğum Günü Hediyesi'),
            self::Review => __('Değerlendirme Ödülü'),
            self::Campaign => __('Kampanya'),
            self::Referral => __('Arkadaş Daveti'),
            self::Tier => __('Üyelik Hediyesi'),
            self::Newsletter => __('Bülten'),
            self::Set => __('Keşif Seti'),
            self::Manual => __('Müşteri Hizmetleri'),
        };
    }
}
