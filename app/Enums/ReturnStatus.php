<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Return life cycle; the steps are pages_account.RETURN_STEPS (Talep
 * Alındı, Kargoda, Kontrol Ediliyor, Para İadesi).
 */
enum ReturnStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Requested = 'requested';
    case InTransit = 'in_transit';
    case Inspecting = 'inspecting';
    case Refunded = 'refunded';
    case Exchanged = 'exchanged';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Talep Alındı'),
            self::InTransit => __('Kargoda'),
            self::Inspecting => __('Kontrol Ediliyor'),
            self::Refunded => __('Para İadesi Yapıldı'),
            self::Exchanged => __('Değişim Yapıldı'),
            self::Rejected => __('Reddedildi'),
            self::Cancelled => __('İptal Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Requested, self::InTransit, self::Inspecting => 'info',
            self::Refunded, self::Exchanged => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'neutral',
        };
    }

    /**
     * Stage of the four-step progress (order-track): the index of the
     * current step, 4 when every step is complete (pages_account.returns).
     */
    public function stage(): int
    {
        return match ($this) {
            self::Requested, self::Cancelled, self::Rejected => 0,
            self::InTransit => 1,
            self::Inspecting => 2,
            self::Refunded, self::Exchanged => 4,
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::InTransit, self::Inspecting], true);
    }
}
