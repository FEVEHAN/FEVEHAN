<?php

namespace App\Filament\Resources\ContactRequests\Pages;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\ContactRequestResource;
use App\Filament\Resources\LiveChats\LiveChatResource;
use App\Models\ContactRequest;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewContactRequest extends ViewRecord
{
    protected static string $resource = ContactRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...RequestStatusActions::make(ContactRequestResource::class),
            Action::make('conversation')
                ->label(__('Görüşmeyi Aç'))
                ->icon(Heroicon::OutlinedChatBubbleLeftRight)
                ->color('gray')
                ->visible(fn (ContactRequest $record): bool => $record->conversation !== null && LiveChatResource::allows('view'))
                ->url(fn (ContactRequest $record): ?string => $record->conversation === null ? null : LiveChatResource::getUrl('view', ['record' => $record->conversation])),
            DeleteAction::make(),
        ];
    }
}
