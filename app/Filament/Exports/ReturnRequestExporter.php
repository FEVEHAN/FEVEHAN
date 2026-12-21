<?php

namespace App\Filament\Exports;

use App\Models\ReturnRequest;
use Filament\Actions\Exports\ExportColumn;

/** İadeler: one row per return with its order, resolution and refund. */
class ReturnRequestExporter extends PanelExporter
{
    protected static ?string $model = ReturnRequest::class;

    /** @return array<int, ExportColumn> */
    public static function getColumns(): array
    {
        return [
            ExportColumn::make('number')->label(__('İade No')),
            ExportColumn::make('order.number')->label(__('Sipariş No')),
            self::day(ExportColumn::make('created_at')->label(__('Tarih'))),
            ExportColumn::make('status')->label(__('Durum'))->state(fn (ReturnRequest $record): string => $record->status->label()),
            ExportColumn::make('reason_label')->label(__('Neden')),
            ExportColumn::make('contact_name')->label(__('Müşteri')),
            ExportColumn::make('contact_email')->label(__('E-posta')),
            self::lira(ExportColumn::make('refund_amount')->label(__('İade Tutarı'))),
            self::day(ExportColumn::make('refunded_at')->label(__('İade Tarihi'))),
        ];
    }
}
