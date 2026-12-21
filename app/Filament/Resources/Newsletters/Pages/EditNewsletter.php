<?php

namespace App\Filament\Resources\Newsletters\Pages;

use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Filament\Resources\Newsletters\Schemas\NewsletterForm;
use App\Filament\Resources\Newsletters\Support\NewsletterActions;
use App\Models\Newsletter;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditNewsletter extends EditRecord
{
    protected static string $resource = NewsletterResource::class;

    /** A newsletter that is planned or gone is not edited: its page opens instead. */
    public function mount(int|string $record): void
    {
        $newsletter = $this->resolveRecord($record);

        if ($newsletter instanceof Newsletter && ! $newsletter->isDraft()) {
            $this->record = $newsletter;
            $this->redirect(NewsletterResource::getUrl('view', ['record' => $newsletter]));

            return;
        }

        parent::mount($record);
    }

    public function getTitle(): string
    {
        return (string) $this->getRecord()->getAttribute('subject');
    }

    protected function getHeaderActions(): array
    {
        return [
            NewsletterActions::preview(),
            NewsletterActions::test(),
            NewsletterActions::schedule(),
            NewsletterActions::send(),
            ActionGroup::make([
                NewsletterActions::duplicate(),
                DeleteAction::make(),
            ]),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return NewsletterForm::prepare($data);
    }
}
