<?php

namespace App\Filament\Resources\KvkkRequests\Pages;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Filament\Resources\Shared\RevealIdentity;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewKvkkRequest extends ViewRecord
{
    protected static string $resource = KvkkRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...RequestStatusActions::make(KvkkRequestResource::class, summaryRequired: true),
            ActionGroup::make([
                RevealIdentity::action(KvkkRequestResource::class, __('Numara yalnız başvuranın kimliğini doğrulamak için kullanılır; her görüntüleme notlara yazılır.')),
                AttachmentDownload::make(fn (): bool => KvkkRequestResource::allows('downloadAttachments')),
            ])
                ->label(__('Kimlik ve Ekler'))
                ->icon(Heroicon::OutlinedIdentification)
                ->button()
                ->color('gray'),
        ];
    }
}
