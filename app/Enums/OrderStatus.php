<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Order life cycle; label and tone as on the order cards (data.py › ORDERS). */
enum OrderStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case PendingPayment = 'pending_payment';
    case Processing = 'processing';
    case Shipped = 'shipped';
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';
    case Returned = 'returned';
    case PartiallyReturned = 'partially_returned';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => __('Ödeme Bekleniyor'),
            self::Processing => __('Hazırlanıyor'),
            self::Shipped => __('Kargoda'),
            self::Delivered => __('Teslim Edildi'),
            self::Cancelled => __('İptal Edildi'),
            self::Returned => __('İade Edildi'),
            self::PartiallyReturned => __('Kısmen İade Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::PendingPayment => 'warning',
            self::Processing, self::Shipped => 'info',
            self::Delivered => 'success',
            self::Cancelled, self::Returned, self::PartiallyReturned => 'neutral',
        };
    }

    /** Still open for the customer (cancel, change the address). */
    public function isOpen(): bool
    {
        return in_array($this, [self::PendingPayment, self::Processing], true);
    }

    /** Reached the customer: reviews and returns are possible. */
    public function wasDelivered(): bool
    {
        return in_array($this, [self::Delivered, self::PartiallyReturned, self::Returned], true);
    }
}
