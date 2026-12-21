<?php

namespace App\Filament\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * "Mağazada Gör": the record's page on the storefront, in a new tab. The
 * address comes from the record (its url accessor unless given); a record
 * whose page cannot be built yet (no slug) shows no link.
 */
final class StorefrontAction
{
    /**
     * @param  (Closure(Model): ?string)|null  $url
     */
    public static function make(?Closure $url = null): Action
    {
        $url ??= fn (Model $record): ?string => $record->getAttribute('url');

        $resolve = function (Model $record) use ($url): ?string {
            try {
                return $url($record);
            } catch (Throwable) {
                return null;
            }
        };

        return Action::make('storefront')
            ->label(__('Mağazada Gör'))
            ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
            ->color('gray')
            ->url(fn (Model $record): ?string => $resolve($record), shouldOpenInNewTab: true)
            ->visible(fn (Model $record): bool => filled($resolve($record)));
    }
}
