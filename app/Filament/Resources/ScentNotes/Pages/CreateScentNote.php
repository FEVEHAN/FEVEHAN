<?php

namespace App\Filament\Resources\ScentNotes\Pages;

use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\ScentNotes\Schemas\ScentNoteForm;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateScentNote extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = ScentNoteResource::class;

    protected function prepareFormData(array $data): array
    {
        return ScentNoteForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return ScentNoteResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
