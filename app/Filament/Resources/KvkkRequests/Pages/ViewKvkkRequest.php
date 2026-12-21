<?php

namespace App\Filament\Resources\KvkkRequests\Pages;

use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\ContactRequests\Support\AttachmentDownload;
use App\Filament\Resources\KvkkRequests\KvkkRequestResource;
use App\Models\AdminNote;
use App\Models\KvkkRequest;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Icons\Heroicon;

class ViewKvkkRequest extends ViewRecord
{
    protected static string $resource = KvkkRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...RequestStatusActions::make(KvkkRequestResource::class, summaryRequired: true),
            ActionGroup::make([
                self::revealIdentityAction(),
                AttachmentDownload::make(fn (): bool => KvkkRequestResource::allows('downloadAttachments')),
            ])
                ->label(__('Kimlik ve Ekler'))
                ->icon(Heroicon::OutlinedIdentification)
                ->button()
                ->color('gray'),
        ];
    }

    /**
     * Shows the national id in a window, to the administrator only; every
     * opening is written to the notes.
     */
    public static function revealIdentityAction(): Action
    {
        return Action::make('revealIdentity')
            ->label(__('Kimlik Numarasını Göster'))
            ->icon(Heroicon::OutlinedIdentification)
            ->authorize(fn (): bool => KvkkRequestResource::allows('revealIdentity'))
            ->modalHeading(__('Kimlik Numarası'))
            ->modalDescription(__('Numara yalnız başvuranın kimliğini doğrulamak için kullanılır; her görüntüleme notlara yazılır.'))
            ->mountUsing(function (Schema $schema, KvkkRequest $record): void {
                $schema->fill();

                AdminNote::query()->create([
                    'notable_type' => $record->getMorphClass(),
                    'notable_id' => $record->getKey(),
                    'user_id' => auth()->id(),
                    'body' => __('Kimlik numarası görüntülendi.'),
                ]);
            })
            ->schema([
                TextEntry::make('national_id_revealed')
                    ->hiddenLabel()
                    ->state(fn (KvkkRequest $record): ?string => $record->national_id)
                    ->fontFamily(FontFamily::Mono)
                    ->copyable(),
            ])
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Kapat'));
    }
}
