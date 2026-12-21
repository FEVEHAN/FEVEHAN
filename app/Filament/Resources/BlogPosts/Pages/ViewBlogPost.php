<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\BlogPost;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewBlogPost extends ViewRecord
{
    protected static string $resource = BlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            StorefrontAction::make(fn (BlogPost $record): ?string => BlogPostForm::state($record) === 'published' ? $record->url : null),
            EditAction::make(),
        ];
    }
}
