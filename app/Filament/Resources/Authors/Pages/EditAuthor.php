<?php

namespace App\Filament\Resources\Authors\Pages;

use App\Filament\Resources\Authors\AuthorResource;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditAuthor extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = AuthorResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), AuthorResource::deletionBlocker(...)),
        ];
    }

    protected function prepareFormData(array $data): array
    {
        return AuthorResource::prepare($data);
    }
}
