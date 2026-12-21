<?php

namespace App\Filament\Exports;

use App\Models\FormSubmission;
use Filament\Actions\Exports\ExportColumn;

/** Form başvuruları: who wrote, what kind, where it stands (the answers stay on the record's page). */
class FormSubmissionExporter extends PanelExporter
{
    protected static ?string $model = FormSubmission::class;

    /** @return array<int, ExportColumn> */
    public static function getColumns(): array
    {
        return [
            self::day(ExportColumn::make('created_at')->label(__('Tarih'))),
            ExportColumn::make('type')->label(__('Tür'))->state(fn (FormSubmission $record): string => $record->type->label()),
            ExportColumn::make('name')->label(__('Ad')),
            ExportColumn::make('email')->label(__('E-posta')),
            ExportColumn::make('phone')->label(__('Telefon')),
            ExportColumn::make('company')->label(__('Şirket')),
            ExportColumn::make('status')->label(__('Durum'))->state(fn (FormSubmission $record): string => $record->status->label()),
            self::day(ExportColumn::make('answered_at')->label(__('Yanıt Tarihi'))),
        ];
    }
}
