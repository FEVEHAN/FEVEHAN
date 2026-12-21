<?php

namespace App\Filament\Support;

use Filament\Actions\ForceDeleteAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Notifications\Notification;
use Filament\Tables\Filters\TrashedFilter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The trash of the panel's lists and pages: a deleted coupon, article,
 * page, campaign, category, scent or author waits here until it is
 * restored or, by the administrator, erased for good. Restoring asks for
 * its address again, which another record may have taken meanwhile; then
 * the reason is told instead of the restore failing silently.
 */
final class Trash
{
    public static function filter(): TrashedFilter
    {
        return TrashedFilter::make();
    }

    public static function restore(): RestoreAction
    {
        return RestoreAction::make()->using(function (Model $record): bool {
            try {
                return (bool) $record->restore();
            } catch (ValidationException $exception) {
                Notification::make()
                    ->danger()
                    ->title(__('Geri yüklenemedi'))
                    ->body((string) collect($exception->errors())->flatten()->first())
                    ->send();

                return false;
            }
        });
    }

    public static function forceDelete(): ForceDeleteAction
    {
        return ForceDeleteAction::make()
            ->modalDescription(__('Kayıt kalıcı olarak silinir ve geri getirilemez.'));
    }

    /** What an edit or view page offers for a trashed record (each hides itself otherwise). @return array<int, RestoreAction|ForceDeleteAction> */
    public static function pageActions(): array
    {
        return [self::restore(), self::forceDelete()];
    }

    /** @return array<int, RestoreBulkAction|ForceDeleteBulkAction> */
    public static function bulkActions(): array
    {
        return [
            RestoreBulkAction::make(),
            ForceDeleteBulkAction::make()
                ->modalDescription(__('Kayıtlar kalıcı olarak silinir ve geri getirilemez.')),
        ];
    }
}
