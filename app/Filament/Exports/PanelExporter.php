<?php

namespace App\Filament\Exports;

use Filament\Actions\Exports\ExportColumn;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Carbon;

/**
 * What every panel export shares: a file that opens in Excel and Numbers, amounts in lira with a decimal comma, dates as day.month.year,
 * and a completion message in Turkish.
 */
abstract class PanelExporter extends Exporter
{
    /** A kuruş amount as lira text: 1.234,50 */
    protected static function lira(ExportColumn $column): ExportColumn
    {
        return $column->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : number_format((int) $state / 100, 2, ',', '.'));
    }

    protected static function day(ExportColumn $column, string $format = 'd.m.Y H:i'): ExportColumn
    {
        return $column->formatStateUsing(fn (mixed $state): ?string => $state === null ? null : Carbon::parse($state)->format($format));
    }

    public static function getCompletedNotificationTitle(Export $export): string
    {
        return __('Dışa aktarma hazır');
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        $body = __(':count kayıt dışa aktarıldı.', ['count' => number_text($export->successful_rows)]);

        if ($failed = $export->getFailedRowsCount()) {
            $body .= ' '.__(':count kayıt aktarılamadı.', ['count' => number_text($failed)]);
        }

        return $body;
    }
}
