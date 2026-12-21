<?php

namespace App\Filament\Resources\Scents\Pages;

use App\Filament\Resources\Scents\ScentResource;
use App\Filament\Resources\Scents\Schemas\ScentForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Scent;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditScent extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = ScentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(fn (Scent $record): ?string => $record->isListed() ? $record->url : null),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), ScentResource::deletionBlocker(...)),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return ScentForm::fill($data);
    }

    protected function prepareFormData(array $data): array
    {
        return ScentForm::prepare($data, (array) ($this->form->getRawState()['pairs'] ?? []));
    }
}
