<?php

namespace App\Filament\Resources\LiveChats\Pages;

use App\Filament\Resources\LiveChats\LiveChatResource;
use Filament\Resources\Pages\ListRecords;

class ListLiveChats extends ListRecords
{
    protected static string $resource = LiveChatResource::class;
}
