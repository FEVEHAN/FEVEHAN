<?php

namespace App\Filament\Resources\Authors\Pages;

use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateAuthor extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = AuthorResource::class;

    protected function prepareFormData(array $data): array
    {
        return AuthorResource::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return AuthorResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
