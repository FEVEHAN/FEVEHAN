<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use App\Enums\Concerns\HasTone;
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/** One invite (pages_account › referral): opened, ordered and waiting, rewarded. */
enum ReferralStatus: string implements HasColor, HasLabel
{
    use HasLabelOptions;
    use HasTone;

    case Opened = 'opened';
    case Pending = 'pending';
    case Rewarded = 'rewarded';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Opened => __('Davet Açıldı'),
            self::Pending => __('Puan Bekliyor'),
            self::Rewarded => trans_choice('{1} :points Puan Kazandınız|[0,*] :points Puan Kazandınız', (int) (config('loyalty.referral')), ['points' => config('loyalty.referral')]),
            self::Cancelled => __('İptal Edildi'),
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Opened, self::Cancelled => 'neutral',
            self::Pending => 'info',
            self::Rewarded => 'success',
        };
    }
}
