<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Campaigns\Schemas\CampaignForm;
use App\Filament\Support\CleansFormData;
use App\Filament\Support\Duplicate;
use App\Filament\Support\RedirectsToNewAddress;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditCampaign extends EditRecord
{
    use CleansFormData, RedirectsToNewAddress;

    protected static string $resource = CampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...Trash::pageActions(),
            Duplicate::campaign(static::getResource()),
            StorefrontAction::make(),
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    protected function prepareFormData(array $data): array
    {
        return CampaignForm::prepare($data);
    }
}
