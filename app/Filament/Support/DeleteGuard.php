<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Deleting a record that others still point at (a category with
 * products, an author with posts) is refused with the reason instead of
 * leaving them without it. The blocker returns that reason, or null.
 */
final class DeleteGuard
{
    /**
     * @param  Closure(Model): ?string  $blocker
     */
    public static function single(DeleteAction $action, Closure $blocker): DeleteAction
    {
        return $action->before(function (DeleteAction $action, Model $record) use ($blocker): void {
            $reason = $blocker($record);

            if ($reason !== null) {
                Notification::make()->danger()->title(__('Silinemedi'))->body($reason)->send();
                $action->cancel();
            }
        });
    }

    /**
     * @param  Closure(Model): ?string  $blocker
     */
    public static function bulk(DeleteBulkAction $action, Closure $blocker): DeleteBulkAction
    {
        return $action->action(function (DeleteBulkAction $action, Collection $records) use ($blocker): void {
            foreach ($records as $record) {
                $reason = $blocker($record);

                if ($reason !== null) {
                    $action->reportBulkProcessingFailure('in-use', message: fn (int $failureCount): string => trans_choice(':count kayıt kullanımda olduğu için silinmedi.', $failureCount, ['count' => $failureCount]));

                    continue;
                }

                $record->delete();
            }
        });
    }
}
