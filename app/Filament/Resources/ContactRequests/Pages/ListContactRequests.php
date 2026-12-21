<?php

namespace App\Filament\Resources\ContactRequests\Pages;

use App\Enums\RequestStatus;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Support\StatusTabs;
use App\Models\ContactRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListContactRequests extends ListRecords
{
    protected static string $resource = ContactRequestResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(ContactRequest::class, RequestStatus::class);
    }
}
