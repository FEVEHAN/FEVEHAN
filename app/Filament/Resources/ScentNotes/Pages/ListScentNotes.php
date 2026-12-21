<?php

namespace App\Filament\Resources\ScentNotes\Pages;

use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Support\Concerns\UndoesBulkActions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListScentNotes extends ListRecords
{
    use UndoesBulkActions;

    protected static string $resource = ScentNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
