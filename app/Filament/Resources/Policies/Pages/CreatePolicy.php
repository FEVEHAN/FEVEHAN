<?php

namespace App\Filament\Resources\Policies\Pages;

use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Policies\PolicyResource;

class CreatePolicy extends CreatePage
{
    protected static string $resource = PolicyResource::class;
}
