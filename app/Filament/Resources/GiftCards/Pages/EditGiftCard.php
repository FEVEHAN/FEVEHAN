<?php

namespace App\Filament\Resources\GiftCards\Pages;

use App\Domain\Notifications\Notifier;
use App\Domain\Product\GiftCardOptions;
use App\Filament\Resources\GiftCards\GiftCardResource;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Str;

class EditGiftCard extends EditRecord
{
    protected static string $resource = GiftCardResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['recipient_email'] = filled($data['recipient_email'] ?? null) ? Str::lower(trim($data['recipient_email'])) : null;
        $data['recipient_phone'] = Notifier::normalizePhone($data['recipient_phone'] ?? null);

        if (array_key_exists('deliver_at', $data)) {
            $data['deliver_at'] = filled($data['deliver_at']) ? GiftCardOptions::sendAt((string) $data['deliver_at']) : null;
        }

        return $data;
    }

    /** A changed recipient, send day or last day is written to the card's notes with its author. */
    protected function afterSave(): void
    {
        $changes = array_intersect_key($this->getRecord()->getChanges(), array_flip(['recipient_name', 'recipient_email', 'recipient_phone', 'deliver_at', 'expires_at']));

        if ($changes === []) {
            return;
        }

        $this->getRecord()->adminNotes()->create([
            'user_id' => auth()->id(),
            'body' => __('Kart düzenlendi: :fields.', ['fields' => collect(array_keys($changes))
                ->map(fn (string $field): string => match ($field) {
                    'recipient_name' => __('alıcı adı'),
                    'recipient_email' => __('alıcı e-postası'),
                    'recipient_phone' => __('alıcı telefonu'),
                    'deliver_at' => __('gönderim tarihi'),
                    default => __('son kullanma tarihi'),
                })
                ->implode(', ')]),
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', ['record' => $this->getRecord()]);
    }
}
