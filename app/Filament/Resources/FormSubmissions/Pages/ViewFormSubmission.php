<?php

namespace App\Filament\Resources\FormSubmissions\Pages;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\FormSubmissions\Actions\ConfirmationActions;
use App\Filament\Resources\FormSubmissions\Actions\JarsReceivedAction;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\FormSubmission;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;

class ViewFormSubmission extends ViewRecord
{
    protected static string $resource = FormSubmissionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            JarsReceivedAction::make(),
            ...ConfirmationActions::make(),
            ...RequestStatusActions::make(FormSubmissionResource::class),
            AttachmentDownload::make(fn (FormSubmission $record): bool => FormSubmissionResource::canDownloadAttachments($record)),
            DeleteAction::make()
                ->after(fn (FormSubmission $record) => FormSubmissionResource::deleteAttachments($record)),
        ];
    }
}
