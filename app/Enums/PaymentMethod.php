<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabelOptions;
use Filament\Support\Contracts\HasLabel;

/** How an order is paid (checkout › payment_method). */
enum PaymentMethod: string implements HasLabel
{
    use HasLabelOptions;

    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case CashOnDelivery = 'cash_on_delivery';

    public function label(): string
    {
        return match ($this) {
            self::Card => __('Kredi veya Banka Kartı'),
            self::BankTransfer => __('Havale / EFT'),
            self::CashOnDelivery => __('Kapıda Ödeme'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Card => 'card',
            self::BankTransfer => 'bank',
            self::CashOnDelivery => 'wallet',
        };
    }
}
