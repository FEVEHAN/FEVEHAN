<?php

namespace App\Filament\Resources\Shared;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * A resource whose model keeps deleted records in a trash: the page of a
 * trashed record can still be opened (to restore or erase it), but not
 * edited; the lists show the trash through the "Silinenler" filter.
 *
 * @mixin \Filament\Resources\Resource
 */
trait HasTrash
{
    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function canEdit(Model $record): bool
    {
        return ! (method_exists($record, 'trashed') && $record->trashed()) && parent::canEdit($record);
    }
}
