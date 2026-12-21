<?php

namespace App\Filament\Exports;

use App\Models\User;
use Filament\Actions\Exports\ExportColumn;

/**
 * Müşteriler: contact details and joining date, nothing else (no password,
 * no consent history, no address). For the administrator only, as the
 * customer list is.
 */
class CustomerExporter extends PanelExporter
{
    protected static ?string $model = User::class;

    /** @return array<int, ExportColumn> */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('customer_number')->label(__('Müşteri No')),
            ExportColumn::make('first_name')->label(__('Ad')),
            ExportColumn::make('last_name')->label(__('Soyad')),
            ExportColumn::make('email')->label(__('E-posta')),
            ExportColumn::make('phone')->label(__('Telefon')),
            ExportColumn::make('locale')->label(__('Dil')),
            self::day(ExportColumn::make('created_at')->label(__('Kayıt Tarihi'))),
        ];
    }
}
