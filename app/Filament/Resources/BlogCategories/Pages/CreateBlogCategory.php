<?php

namespace App\Filament\Resources\BlogCategories\Pages;

use App\Filament\Resources\BlogCategories\BlogCategoryResource;
use App\Filament\Support\CleansFormData;
use Filament\Resources\Pages\CreateRecord;

class CreateBlogCategory extends CreateRecord
{
    use CleansFormData;

    protected static string $resource = BlogCategoryResource::class;

    protected function getRedirectUrl(): string
    {
        return BlogCategoryResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
