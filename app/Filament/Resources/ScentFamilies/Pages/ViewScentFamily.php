<?php

namespace App\Filament\Resources\ScentFamilies\Pages;

use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Support\StorefrontAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewScentFamily extends ViewRecord
{
    protected static string $resource = ScentFamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(),
            EditAction::make(),
        ];
    }
}
