<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Where a parcel is, as the carrier reports it (order tracking timeline). */
enum ShipmentStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Pending = 'pending';
    case Shipped = 'shipped';
    case InTransit = 'in_transit';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Hazırlanıyor'),
            self::Shipped => __('Kargoya Verildi'),
            self::InTransit => __('Transfer Merkezinde'),
            self::OutForDelivery => __('Dağıtıma Çıktı'),
            self::Delivered => __('Teslim Edildi'),
            self::Failed => __('Teslim Edilemedi'),
            self::Returned => __('Göndericiye İade'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Shipped, self::InTransit, self::OutForDelivery => 'info',
            self::Delivered => 'success',
            self::Failed => 'danger',
            self::Returned => 'neutral',
        };
    }
}
