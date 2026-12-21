<?php

namespace App\Filament\Exports;

use App\Models\Coupon;
use Filament\Actions\Exports\ExportColumn;

/** Kuponlar: one row per coupon with its limits and use. */
class CouponExporter extends PanelExporter
{
    protected static ?string $model = Coupon::class;

    /** @return array<int, ExportColumn> */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('code')->label(__('Kod')),
            ExportColumn::make('type')->label(__('Tür'))->state(fn (Coupon $record): string => $record->type->label()),
            ExportColumn::make('value')->label(__('Değer')),
            ExportColumn::make('used_count')->label(__('Kullanım')),
            ExportColumn::make('usage_limit')->label(__('Kullanım Sınırı')),
            self::day(ExportColumn::make('starts_at')->label(__('Başlangıç'))),
            self::day(ExportColumn::make('expires_at')->label(__('Bitiş'))),
            ExportColumn::make('is_active')->label(__('Etkin'))->state(fn (Coupon $record): string => $record->is_active ? __('Evet') : __('Hayır')),
            ExportColumn::make('source')->label(__('Kaynak')),
        ];
    }
}
