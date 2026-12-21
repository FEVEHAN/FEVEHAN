<?php

namespace App\Filament\Resources\BlogPosts\Pages;

use App\Filament\Resources\BlogPosts\BlogPostResource;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Concerns\CreatesWithDrafts;
use App\Models\BlogPost;
use Filament\Resources\Pages\CreateRecord;

class CreateBlogPost extends CreateRecord
{
    use CleansFormData, CreatesWithDrafts;

    protected static string $resource = BlogPostResource::class;

    protected function prepareFormData(array $data): array
    {
        return BlogPostForm::prepare($data);
    }

    protected function afterCreate(): void
    {
        /** @var BlogPost $post */
        $post = $this->getRecord();
        $state = $this->form->getRawState();

        BlogPostForm::syncProducts($post, (array) ($state['product_ids'] ?? []), $state['inline_product_id'] ?? null);
    }

    protected function getRedirectUrl(): string
    {
        return BlogPostResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
