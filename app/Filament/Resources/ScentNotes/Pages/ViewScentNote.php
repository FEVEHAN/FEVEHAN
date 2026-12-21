<?php

namespace App\Filament\Resources\ScentNotes\Pages;

use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Support\StorefrontAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewScentNote extends ViewRecord
{
    protected static string $resource = ScentNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(),
            EditAction::make(),
        ];
    }
}
