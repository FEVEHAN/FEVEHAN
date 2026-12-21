<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Campaigns\Schemas\CampaignForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\CreatesInSteps;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Component;

class CreateCampaign extends CreateRecord
{
    use CleansFormData;
    use CreatesInSteps;

    protected static string $resource = CampaignResource::class;

    protected function prepareFormData(array $data): array
    {
        return CampaignForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        return CampaignResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    /** @return array<string, Component> */
    protected function formParts(): array
    {
        return CampaignForm::parts();
    }
}
