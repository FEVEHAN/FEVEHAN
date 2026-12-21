<?php

namespace App\Filament\Resources\CorporatePages\Pages;

use App\Filament\Resources\CorporatePages\CorporatePageResource;
use App\Filament\Resources\ServicePages\Pages\ListServicePages;

class ListCorporatePages extends ListServicePages
{
    protected static string $resource = CorporatePageResource::class;
}
