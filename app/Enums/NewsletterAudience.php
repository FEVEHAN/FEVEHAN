<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/**
 * Whom a newsletter goes to; more than one can be chosen. Someone who left
 * is in none of them.
 */
enum NewsletterAudience: string implements HasLabel
{
    use HasLabelOptions;

    /** Ticked the consent box and pressed the confirmation link. */
    case Confirmed = 'confirmed';

    /** Ticked the consent box, has not pressed the link yet. */
    case Pending = 'pending';

    /** Customer accounts with the campaign e-mail consent. */
    case Customers = 'customers';

    public function label(): string
    {
        return match ($this) {
            self::Confirmed => __('Onaylı aboneler'),
            self::Pending => __('Onay bekleyen aboneler'),
            self::Customers => __('İzinli müşteriler'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Confirmed => __('Bültene yazılıp e-postadaki bağlantıyla onaylayanlar.'),
            self::Pending => __('İzin kutusunu işaretleyip bağlantıya henüz basmayanlar. E-postalarında onay bağlantısı da olur.'),
            self::Customers => __('Hesabında ya da siparişinde kampanya e-postasına izin veren müşteriler.'),
        };
    }
}
