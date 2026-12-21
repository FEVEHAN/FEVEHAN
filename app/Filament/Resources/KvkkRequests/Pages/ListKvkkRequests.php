<?php

namespace App\Filament\Resources\KvkkRequests\Pages;

use App\Enums\RequestStatus;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Support\StatusTabs;
use App\Models\KvkkRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListKvkkRequests extends ListRecords
{
    protected static string $resource = KvkkRequestResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(KvkkRequest::class, RequestStatus::class);
    }
}
