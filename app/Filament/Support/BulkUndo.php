<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * "Geri Al" for a bulk action that can be undone (admin.html › Toplu
 * İşlemler): the values the action is about to change are kept for a short
 * time on the server, and the notice that tells the result carries a button
 * for 10 seconds that puts them back. The list page listens for the event
 * (UndoesBulkActions); nothing the browser sends is trusted but the token.
 */
final class BulkUndo
{
    public const SECONDS = 10;

    /**
     * @param  list<string>  $attributes  the columns the action changes
     * @param  Closure(Collection<int, Model>): int|null  $run  returns how many were changed (null: all selected)
     * @return Closure(Collection<int, Model>): void
     */
    public static function wrap(array $attributes, string $done, Closure $run): Closure
    {
        return function (Collection $records) use ($attributes, $done, $run): void {
            $before = $records->mapWithKeys(fn (Model $record): array => [
                $record->getKey() => collect($attributes)->mapWithKeys(fn (string $attribute): array => [$attribute => $record->getRawOriginal($attribute)])->all(),
            ])->all();

            $count = $run($records) ?? $records->count();
            $model = $records->first()::class;
            $token = (string) Str::uuid();

            Cache::put(self::key($token), ['user' => auth()->id(), 'model' => $model, 'before' => $before], now()->addMinutes(2));

            Notification::make()
                ->success()
                ->title(trans_choice($done, $count))
                ->duration(self::SECONDS * 1000)
                ->actions([
                    Action::make('undo')
                        ->label(__('Geri Al'))
                        ->button()
                        ->color('gray')
                        ->dispatch('bulk-undo', ['token' => $token])
                        ->close(),
                ])
                ->send();
        };
    }

    /** Puts the kept values back; false when the time ran out or the notice is not this user's. */
    public static function undo(string $token): bool
    {
        $kept = Cache::pull(self::key($token));

        if (! is_array($kept) || ($kept['user'] ?? null) !== auth()->id()) {
            return false;
        }

        /** @var class-string<Model> $model */
        $model = $kept['model'];

        $model::query()->whereKey(array_keys($kept['before']))->get()->each(function (Model $record) use ($kept): void {
            $record->forceFill($kept['before'][$record->getKey()])->save();
        });

        return true;
    }

    private static function key(string $token): string
    {
        return 'bulk-undo:'.$token;
    }
}
