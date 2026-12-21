<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\Schemas\NewsletterForm;
use Filament\Actions\Action;
use Filament\Resources\Pages\CreateRecord;

class CreateNewsletter extends CreateRecord
{
    protected static string $resource = NewsletterResource::class;

    protected static bool $canCreateAnother = false;

    public function getSubheading(): string
    {
        return __('Taslağı kaydedince ön izleme, deneme ve gönderme düğmeleri açılır. Siz göndermeden kimseye gitmez.');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('Taslağı Kaydet'));
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return NewsletterForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return NewsletterResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
