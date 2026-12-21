<?php

namespace App\Filament\Resources\FormSubmissions\Pages;

use App\Enums\RequestStatus;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Filament\Support\StatusTabs;
use App\Models\FormSubmission;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;

class ListFormSubmissions extends ListRecords
{
    protected static string $resource = FormSubmissionResource::class;

    /** @return array<string, Tab> */
    public function getTabs(): array
    {
        return StatusTabs::make(FormSubmission::class, RequestStatus::class);
    }
}
