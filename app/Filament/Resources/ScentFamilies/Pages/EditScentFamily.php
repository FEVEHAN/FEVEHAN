<?php

namespace App\Filament\Resources\ScentFamilies\Pages;

use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\StorefrontAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditScentFamily extends EditRecord
{
    use CleansFormData;

    protected static string $resource = ScentFamilyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), ScentFamilyResource::deletionBlocker(...)),
        ];
    }
}
