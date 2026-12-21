<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Enums\NewsletterStatus;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Support\StatusTabs;
use App\Models\Newsletter;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListNewsletters extends ListRecords
{
    protected static string $resource = NewsletterResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('Yeni Bülten'))];
    }

    public function getTabs(): array
    {
        return StatusTabs::make(Newsletter::class, NewsletterStatus::class);
    }
}
