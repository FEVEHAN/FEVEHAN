<?php

namespace App\Filament\Resources\Reviews\Pages;

use App\Filament\Resources\Reviews\ReviewActions;
use App\Filament\Resources\Reviews\ReviewResource;
use Filament\Resources\Pages\ViewRecord;

class ViewReview extends ViewRecord
{
    protected static string $resource = ReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ReviewActions::publish(),
            ReviewActions::reject(),
            ReviewActions::reply(),
            ReviewActions::remove(),
        ];
    }
}
