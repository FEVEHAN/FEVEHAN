<?php

namespace App\Filament\Resources\CorporateQuotes\Pages;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\CorporateQuotes\CorporateQuoteResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewCorporateQuote extends ViewRecord
{
    protected static string $resource = CorporateQuoteResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...RequestStatusActions::make(CorporateQuoteResource::class),
            DeleteAction::make(),
        ];
    }
}
