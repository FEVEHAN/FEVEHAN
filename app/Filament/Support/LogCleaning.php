<?php

namespace App\Filament\Support;

use App\Models\ActivityLog;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Cleaning a log table in the panel (notification and activity logs): one
 * line, a selection or the whole table. Only for the resource's own
 * "delete" and "deleteAny" abilities (the administrator), each behind a
 * confirmation. Cleaning is itself written to the activity log as one
 * "cleared" line, so the trail records that it was cleaned, by whom and
 * how many lines went.
 */
final class LogCleaning
{
    /**
     * "Tümünü Temizle": every line of the table, whatever the filters.
     *
     * @param  class-string<Model>  $model
     * @param  class-string  $resource  uses AuthorizesByRole
     */
    public static function all(string $model, string $resource): Action
    {
        return Action::make('clearAll')
            ->label(__('Tümünü Temizle'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => $resource::allows('deleteAny'))
            ->requiresConfirmation()
            ->modalHeading(__('Tüm kayıtlar temizlensin mi?'))
            ->modalDescription(function () use ($model): string {
                $count = $model::query()->count();

                return trans_choice('Filtrelerden bağımsız olarak tablodaki :count kaydın tamamı silinir. Bu işlem geri alınamaz.', $count, ['count' => number_text($count)]);
            })
            ->modalSubmitActionLabel(__('Tümünü Temizle'))
            ->action(function () use ($model): void {
                $count = $model::query()->count();
                $model::query()->delete();

                self::record($model, $count);
                self::done($count);
            });
    }

    /** "Seçilenleri Temizle": the ticked lines. */
    /**
     * @param  class-string<Model>  $model
     * @param  class-string  $resource  uses AuthorizesByRole
     */
    public static function selected(string $model, string $resource): BulkAction
    {
        return BulkAction::make('clearSelected')
            ->label(__('Seçilenleri Temizle'))
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (): bool => $resource::allows('deleteAny'))
            ->requiresConfirmation()
            ->modalHeading(__('Seçilen kayıtlar temizlensin mi?'))
            ->modalDescription(__('Seçilen kayıtlar silinir. Bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('Seçilenleri Temizle'))
            ->deselectRecordsAfterCompletion()
            ->action(function (Collection $records) use ($model): void {
                $count = $records->count();
                $model::query()->whereKey($records->modelKeys())->delete();

                self::record($model, $count);
                self::done($count);
            });
    }

    /** "Temizle": one line. */
    public static function line(string $model): DeleteAction
    {
        return DeleteAction::make('clear')
            ->label(__('Temizle'))
            ->icon(Heroicon::OutlinedTrash)
            ->modalHeading(__('Kayıt temizlensin mi?'))
            ->modalDescription(__('Kayıt silinir. Bu işlem geri alınamaz.'))
            ->modalSubmitActionLabel(__('Temizle'))
            ->successNotificationTitle(__('Kayıt temizlendi.'))
            ->after(fn () => self::record($model, 1));
    }

    private static function done(int $count): void
    {
        Notification::make()
            ->title(__(':count kayıt temizlendi.', ['count' => number_text($count)]))
            ->success()
            ->send();
    }

    /** One line in the activity log: who cleaned which log and how many lines went. */
    private static function record(string $model, int $count): void
    {
        $actor = auth()->user();

        if ($count === 0 || ! $actor instanceof User) {
            return;
        }

        ActivityLog::query()->create([
            'user_id' => $actor->getKey(),
            'event' => 'cleared',
            'subject_type' => $model,
            'subject_id' => 0,
            'subject_label' => __(':count kayıt', ['count' => number_text($count)]),
            'changes' => null,
        ]);
    }
}
