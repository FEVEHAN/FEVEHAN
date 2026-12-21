<?php

namespace App\Filament\Resources\Pages\Pages;

use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\CreatesWithDrafts;
use Filament\Resources\Pages\CreateRecord;

class CreatePage extends CreateRecord
{
    use CleansFormData, CreatesWithDrafts;

    protected static string $resource = PageResource::class;

    protected function prepareFormData(array $data): array
    {
        return PageForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
