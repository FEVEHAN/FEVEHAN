<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateCategory extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = CategoryResource::class;

    protected function prepareFormData(array $data): array
    {
        return CategoryForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return CategoryResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
