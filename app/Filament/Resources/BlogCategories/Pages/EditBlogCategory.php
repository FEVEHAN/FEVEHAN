<?php

namespace App\Filament\Resources\BlogCategories\Pages;

use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditBlogCategory extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = BlogCategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteGuard::single(DeleteAction::make(), BlogCategoryResource::deletionBlocker(...)),
        ];
    }
}
