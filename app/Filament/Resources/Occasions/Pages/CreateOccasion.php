<?php

namespace App\Filament\Resources\Occasions\Pages;

use App\Filament\Resources\Occasions\OccasionResource;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateOccasion extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = OccasionResource::class;

    protected function getRedirectUrl(): string
    {
        return OccasionResource::getUrl('index');
    }
}
