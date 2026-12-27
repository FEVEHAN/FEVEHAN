<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** Whether the money of a refund has left: not yet, sent, or refused by the provider. */
enum PaymentRefundStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Pending = 'pending';
    case Done = 'done';
    case Failed = 'failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Gönderilecek'),
            self::Done => __('Gönderildi'),
            self::Failed => __('Gönderilemedi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Done => 'success',
            self::Failed => 'danger',
        };
    }
}
