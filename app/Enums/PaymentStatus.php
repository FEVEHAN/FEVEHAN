<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** State of the money of an order or of one payment attempt. */
enum PaymentStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Pending = 'pending';
    case Paid = 'paid';
    case Failed = 'failed';
    case Refunded = 'refunded';
    case PartiallyRefunded = 'partially_refunded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Ödeme Bekleniyor'),
            self::Paid => __('Ödendi'),
            self::Failed => __('Ödeme Başarısız'),
            self::Refunded => __('İade Edildi'),
            self::PartiallyRefunded => __('Kısmen İade Edildi'),
            self::Cancelled => __('İptal Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Paid => 'success',
            self::Failed => 'danger',
            self::Refunded, self::PartiallyRefunded, self::Cancelled => 'neutral',
        };
    }
}
