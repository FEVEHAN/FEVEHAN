<?php

namespace App\Filament\Resources\Scents\Pages;

use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Resources\Scents\Schemas\ScentForm;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateScent extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = ScentResource::class;

    protected function prepareFormData(array $data): array
    {
        return ScentForm::prepare($data, (array) ($this->form->getRawState()['pairs'] ?? []));
    }

    protected function getRedirectUrl(): string
    {
        return ScentResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
