<?php

namespace App\Filament\Resources\GiftCards;

use App\Events\GiftCardResent;
use App\Models\GiftCard;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The gift card actions shared by the table and the view page
 * (docs/40-blueprints/gift-cards.md › Eylemler). Every change leaves a
 * note with its author.
 */
final class GiftCardActions
{
    /** “Yeniden Gönder”: the gift card e-mail again, to the same or a corrected address. */
    public static function resend(): Action
    {
        return Action::make('resend')
            ->label(__('Yeniden Gönder'))
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->modalHeading(__('Hediye Kartını Yeniden Gönder'))
            ->modalDescription(__('Kart e-postası alıcıya şimdi yeniden gönderilir. Adres yanlışsa düzeltin.'))
            ->modalSubmitActionLabel(__('Gönder'))
            ->fillForm(fn (GiftCard $record): array => ['recipient_email' => $record->recipient_email])
            ->schema([
                TextInput::make('recipient_email')
                    ->label(__('Alıcı E-postası'))
                    ->email()
                    ->required()
                    ->maxLength(255),
            ])
            ->visible(fn (GiftCard $record): bool => $record->is_active && ! $record->is_expired && GiftCardResource::allows('resend'))
            ->authorize(fn (): bool => GiftCardResource::allows('resend'))
            ->action(function (array $data, GiftCard $record): void {
                $email = Str::lower(trim((string) $data['recipient_email']));

                DB::transaction(function () use ($record, $email): void {
                    $previous = $record->recipient_email;

                    $record->forceFill(['recipient_email' => $email, 'delivered_at' => now()])->save();

                    $record->adminNotes()->create([
                        'user_id' => auth()->id(),
                        'body' => $previous !== null && $previous !== $email
                            ? __('Kart yeniden gönderildi; alıcı e-postası :old yerine :new oldu.', ['old' => $previous, 'new' => $email])
                            : __('Kart :email adresine yeniden gönderildi.', ['email' => $email]),
                    ]);
                });

                GiftCardResent::dispatch($record);

                Notification::make()
                    ->success()
                    ->title(__('Hediye kartı :email adresine gönderildi.', ['email' => $email]))
                    ->send();
            });
    }

    /** “Devre Dışı Bırak” / “Etkinleştir”, with the reason as a note. */
    public static function toggle(): Action
    {
        return Action::make('toggle')
            ->label(fn (GiftCard $record): string => $record->is_active ? __('Devre Dışı Bırak') : __('Etkinleştir'))
            ->icon(fn (GiftCard $record): Heroicon => $record->is_active ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
            ->color(fn (GiftCard $record): string => $record->is_active ? 'danger' : 'success')
            ->requiresConfirmation()
            ->modalHeading(fn (GiftCard $record): string => $record->is_active ? __('Kartı Devre Dışı Bırak') : __('Kartı Etkinleştir'))
            ->modalDescription(fn (GiftCard $record): string => $record->is_active
                ? __('Kart ödemede kabul edilmez; bakiyesi korunur.')
                : __('Kart, süresi dolmadıysa yeniden kullanılabilir.'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('Gerekçe'))
                    ->required()
                    ->maxLength(500)
                    ->rows(3),
            ])
            ->visible(fn (): bool => GiftCardResource::allows('toggle'))
            ->authorize(fn (): bool => GiftCardResource::allows('toggle'))
            ->action(function (array $data, GiftCard $record): void {
                DB::transaction(function () use ($data, $record): void {
                    $record->forceFill(['is_active' => ! $record->is_active])->save();

                    $record->adminNotes()->create([
                        'user_id' => auth()->id(),
                        'body' => ($record->is_active ? __('Kart etkinleştirildi: :reason', ['reason' => $data['reason']]) : __('Kart devre dışı bırakıldı: :reason', ['reason' => $data['reason']])),
                    ]);
                });

                Notification::make()
                    ->success()
                    ->title($record->is_active ? __('Kart etkinleştirildi.') : __('Kart devre dışı bırakıldı.'))
                    ->send();
            });
    }
}
