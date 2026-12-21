<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** What a person may do: customers shop; the panel roles run the shop. */
enum UserRole: string implements HasLabel
{
    use HasLabelOptions;

    case Customer = 'customer';
    case Admin = 'admin';
    case Editor = 'editor';
    case Support = 'support';

    public function label(): string
    {
        return match ($this) {
            self::Customer => __('Müşteri'),
            self::Admin => __('Yönetici'),
            self::Editor => __('Editör'),
            self::Support => __('Destek'),
        };
    }
}
