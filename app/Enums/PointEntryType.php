<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * A line of the points ledger (docs/30-operations/50-loyalty.md § 8). The
 * label is the start of the history row (“Arkadaş daveti: Deniz Y.”); an
 * order's points read “Bekliyor” until final and “Kesinleşti” after
 * (PointEntry::title).
 */
enum PointEntryType: string implements HasLabel
{
    use HasLabelOptions;

    case EarnOrder = 'earn_order';
    case Welcome = 'welcome';
    case Birthday = 'birthday';
    case Referral = 'referral';
    case Container = 'container';
    case Review = 'review';
    case Spend = 'spend';
    case Refund = 'refund';
    case Expire = 'expire';
    case Adjust = 'adjust';
    case Cancel = 'cancel';

    public function label(): string
    {
        return match ($this) {
            self::EarnOrder => __('Sipariş puanı'),
            self::Welcome => __('Hoş geldin hediyesi'),
            self::Birthday => __('Doğum günü hediyesi'),
            self::Referral => __('Arkadaş daveti'),
            self::Container => __('Boş kap'),
            self::Review => __('Değerlendirme'),
            self::Spend => __('Siparişte kullanıldı'),
            self::Refund => __('İadede geri yüklendi'),
            self::Expire => __('Süresi doldu'),
            self::Adjust => __('Düzeltme'),
            self::Cancel => __('İptal edildi'),
        };
    }

    /** Adds points (the others take them away). */
    public function isCredit(): bool
    {
        return ! in_array($this, [self::Spend, self::Expire, self::Cancel], true);
    }
}
