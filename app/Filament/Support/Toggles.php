<?php

namespace App\Filament\Support;

use Filament\Resources\Resource;
use Filament\Tables\Columns\ToggleColumn;
use Illuminate\Database\Eloquent\Model;

/**
 * An on/off switch in a list row ("Yayında", "Öne çıkan", "Aktif"). It
 * follows the resource's own edit rule, so whoever may not edit the record
 * sees the state and cannot change it, and a record in the trash stays put.
 */
final class Toggles
{
    /** @param  class-string<resource>  $resource */
    public static function column(string $resource, string $name, string $label): ToggleColumn
    {
        return ToggleColumn::make($name)
            ->label($label)
            ->disabled(fn (Model $record): bool => ! $resource::canEdit($record));
    }
}
