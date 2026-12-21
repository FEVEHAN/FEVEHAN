<?php

namespace App\Filament\Resources\Policies\Pages;

use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Policies\PolicyResource;

class EditPolicy extends EditPage
{
    protected static string $resource = PolicyResource::class;
}
