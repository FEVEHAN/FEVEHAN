<?php

namespace App\Filament\Resources\ReturnRequests\Pages;

use App\Enums\ReturnStatus;
use App\Filament\Resources\ReturnRequests\ReturnRequestResource;
use App\Filament\Support\StatusTabs;
use App\Models\ReturnRequest;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListReturnRequests extends ListRecords
{
    protected static string $resource = ReturnRequestResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(ReturnRequest::class, ReturnStatus::class);
    }
}
