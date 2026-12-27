<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\SavesEditsSafely;
use App\Filament\Support\Duplicate;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\BlogPost;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditBlogPost extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress, SavesEditsSafely;

    protected static string $resource = BlogPostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            Duplicate::post(static::getResource()),
            StorefrontAction::make(fn (BlogPost $record): ?string => BlogPostForm::state($record) === 'published' ? $record->url : null),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var BlogPost $post */
        $post = $this->getRecord();

        return BlogPostForm::fill($data, $post);
    }

    protected function prepareFormData(array $data): array
    {
        /** @var BlogPost $post */
        $post = $this->getRecord();

        return BlogPostForm::prepare($data, $post);
    }

    protected function afterSave(): void
    {
        /** @var BlogPost $post */
        $post = $this->getRecord();
        $state = $this->form->getRawState();

        BlogPostForm::syncProducts($post, (array) ($state['product_ids'] ?? []), $state['inline_product_id'] ?? null);
    }
}
