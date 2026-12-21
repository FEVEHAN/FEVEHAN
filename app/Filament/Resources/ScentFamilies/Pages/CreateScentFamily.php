<?php

namespace App\Filament\Resources\ScentFamilies\Pages;

use App\Filament\Resources\ScentFamilies\ScentFamilyResource;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateScentFamily extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = ScentFamilyResource::class;

    protected function getRedirectUrl(): string
    {
        return ScentFamilyResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
