<?php

namespace App\Filament\Resources\CorporateQuotes\Pages;

use App\Enums\RequestStatus;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use App\Filament\Support\StatusTabs;
use App\Models\CorporateQuote;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListCorporateQuotes extends ListRecords
{
    protected static string $resource = CorporateQuoteResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(CorporateQuote::class, RequestStatus::class);
    }
}
