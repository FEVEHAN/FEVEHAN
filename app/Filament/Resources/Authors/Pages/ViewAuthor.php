<?php

namespace App\Filament\Resources\Authors\Pages;

use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewAuthor extends ViewRecord
{
    protected static string $resource = AuthorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(),
            EditAction::make(),
        ];
    }
}
