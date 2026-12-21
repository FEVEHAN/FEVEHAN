<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\Support\NewsletterActions;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewNewsletter extends ViewRecord
{
    protected static string $resource = NewsletterResource::class;

    public function getTitle(): string
    {
        return (string) $this->getRecord()->getAttribute('subject');
    }

    protected function getHeaderActions(): array
    {
        return [
            NewsletterActions::duplicate(),
            EditAction::make(),
            NewsletterActions::unschedule(),
            NewsletterActions::stop(),
            NewsletterActions::resume(),
            NewsletterActions::retry(),
        ];
    }
}
