<?php

namespace App\Filament\Resources\Categories\Pages;

use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCategory extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), CategoryResource::deletionBlocker(...)),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return CategoryForm::fill($data);
    }

    protected function prepareFormData(array $data): array
    {
        return CategoryForm::prepare($data);
    }
}
