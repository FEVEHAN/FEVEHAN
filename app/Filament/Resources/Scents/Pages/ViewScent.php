<?php

namespace App\Filament\Resources\Scents\Pages;

use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Scent;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewScent extends ViewRecord
{
    protected static string $resource = ScentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(fn (Scent $record): ?string => $record->isListed() ? $record->url : null),
            EditAction::make(),
        ];
    }
}
