<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Forms kept in form_submissions (the ones with their own table are
 * contact, corporate quotes and KVKK requests). Labels are the page titles.
 */
enum FormType: string implements HasLabel
{
    use HasLabelOptions;

    case Wholesale = 'wholesale';
    case Events = 'events';
    case SpaceScenting = 'space-scenting';
    case EarlyAccess = 'early-access';
    case Careers = 'careers';
    case BoxBuilder = 'box-builder';
    /** “Boş Kap Gönder” (İadelerim): a free pickup of empty jars, points for each one checked. */
    case EmptyJars = 'empty-jars';
    /** “Mum Kabı Yenileme”: a paid jar re-pouring order; order_number, order_item_id, product, jars, address. */
    case JarRefill = 'jar-refill';
    /** The NPS question of the satisfaction-survey e-mail: score (0–10), comment, order_number. */
    case Satisfaction = 'satisfaction';

    public function label(): string
    {
        return match ($this) {
            self::EmptyJars => __('Boş Kap Gönderimi'),
            self::JarRefill => __('Mum Kabı Yenileme'),
            self::Satisfaction => __('Memnuniyet'),
            self::Wholesale => __('Toptan Satış'),
            self::Events => __('Düğün ve Özel Günler'),
            self::SpaceScenting => __('Mekân Kokulandırma'),
            self::EarlyAccess => __('Erken Erişim'),
            self::Careers => __('Kariyer'),
            self::BoxBuilder => __('Kendi Setinizi Oluşturun'),
        };
    }
}
