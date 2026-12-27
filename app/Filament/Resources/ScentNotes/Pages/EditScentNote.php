<?php

namespace App\Filament\Resources\ScentNotes\Pages;

use App\Filament\Resources\ScentNotes\ScentNoteResource;
use App\Filament\Resources\ScentNotes\Schemas\ScentNoteForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditScentNote extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = ScentNoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), ScentNoteResource::deletionBlocker(...)),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ScentNoteForm::fill($data);
    }

    protected function prepareFormData(array $data): array
    {
        return ScentNoteForm::prepare($data);
    }
}
