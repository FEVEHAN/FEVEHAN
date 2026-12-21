<?php

namespace App\Filament\Resources\Subscriptions;

use App\Enums\SubscriptionStatus;
use App\Events\SubscriptionCancelled;
use App\Models\Subscription;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;

/**
 * The subscription's state actions (docs/40-blueprints/subscriptions.md ›
 * Eylemler): pause, resume, move the next delivery, cancel.
 */
final class SubscriptionActions
{
    /** @return list<Action> */
    public static function all(): array
    {
        return [self::pause(), self::resume(), self::reschedule(), self::cancel()];
    }

    public static function pause(): Action
    {
        return Action::make('pause')
            ->label(__('Duraklat'))
            ->icon(Heroicon::OutlinedPauseCircle)
            ->color('warning')
            ->modalHeading(__('Aboneliği Duraklat'))
            ->modalDescription(__('Seçilen tarihe kadar teslimat yapılmaz ve ödeme alınmaz.'))
            ->modalSubmitActionLabel(__('Duraklat'))
            ->schema([
                DatePicker::make('paused_until')
                    ->label(__('Duraklatma Bitişi'))
                    ->required()
                    ->minDate(today()->addDay())
                    ->maxDate(today()->addMonths(6)),
            ])
            ->visible(fn (Subscription $record): bool => $record->status === SubscriptionStatus::Active && SubscriptionResource::allows('manage'))
            ->authorize(fn (): bool => SubscriptionResource::allows('manage'))
            ->action(function (array $data, Subscription $record): void {
                $record->forceFill([
                    'status' => SubscriptionStatus::Paused,
                    'paused_until' => Carbon::parse($data['paused_until'])->toDateString(),
                ])->save();
                self::note($record, __('Duraklatıldı; :date tarihine kadar teslimat ve ödeme yok.', ['date' => Carbon::parse($data['paused_until'])->format('d.m.Y')]));

                Notification::make()->success()->title(__('Abonelik duraklatıldı.'))->send();
            });
    }

    public static function resume(): Action
    {
        return Action::make('resume')
            ->label(__('Sürdür'))
            ->icon(Heroicon::OutlinedPlayCircle)
            ->color('success')
            ->modalHeading(__('Aboneliği Sürdür'))
            ->modalSubmitActionLabel(__('Sürdür'))
            ->fillForm(fn (Subscription $record): array => [
                'next_delivery_at' => ($record->paused_until !== null && $record->paused_until->isAfter(today())
                    ? $record->paused_until
                    : today()->addDay())->toDateString(),
            ])
            ->schema([
                DatePicker::make('next_delivery_at')
                    ->label(__('Sonraki Teslimat'))
                    ->required()
                    ->minDate(today()->addDay()),
            ])
            ->visible(fn (Subscription $record): bool => $record->status === SubscriptionStatus::Paused && SubscriptionResource::allows('manage'))
            ->authorize(fn (): bool => SubscriptionResource::allows('manage'))
            ->action(function (array $data, Subscription $record): void {
                $record->forceFill([
                    'status' => SubscriptionStatus::Active,
                    'paused_until' => null,
                    'next_delivery_at' => Carbon::parse($data['next_delivery_at'])->toDateString(),
                    'payment_attempts' => 0,
                    'payment_failed_at' => null,
                ])->save();
                self::note($record, __('Sürdürüldü; sonraki teslimat :date.', ['date' => Carbon::parse($data['next_delivery_at'])->format('d.m.Y')]));

                Notification::make()->success()->title(__('Abonelik sürdürüldü.'))->send();
            });
    }

    public static function reschedule(): Action
    {
        return Action::make('reschedule')
            ->label(__('Sonraki Tarihi Değiştir'))
            ->icon(Heroicon::OutlinedCalendarDays)
            ->modalHeading(__('Sonraki Teslimat Tarihi'))
            ->modalSubmitActionLabel(__('Kaydet'))
            ->fillForm(fn (Subscription $record): array => ['next_delivery_at' => $record->next_delivery_at?->toDateString()])
            ->schema([
                DatePicker::make('next_delivery_at')
                    ->label(__('Sonraki Teslimat'))
                    ->required()
                    ->minDate(today()->addDay()),
            ])
            ->visible(fn (Subscription $record): bool => $record->status === SubscriptionStatus::Active && SubscriptionResource::allows('manage'))
            ->authorize(fn (): bool => SubscriptionResource::allows('manage'))
            ->action(function (array $data, Subscription $record): void {
                $before = $record->next_delivery_at?->format('d.m.Y');
                $record->forceFill(['next_delivery_at' => Carbon::parse($data['next_delivery_at'])->toDateString()])->save();
                self::note($record, __('Sonraki teslimat :from tarihinden :to tarihine alındı.', ['from' => $before ?? __('Yok'), 'to' => Carbon::parse($data['next_delivery_at'])->format('d.m.Y')]));

                Notification::make()->success()->title(__('Sonraki teslimat tarihi değişti.'))->send();
            });
    }

    /** E-mail: subscription-cancelled. */
    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(__('İptal Et'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(__('Aboneliği İptal Et'))
            ->modalDescription(__('Sonraki teslimatlar yapılmaz; müşteriye e-postayla bildirilir.'))
            ->modalSubmitActionLabel(__('İptal Et'))
            ->schema([
                Textarea::make('cancel_reason')
                    ->label(__('Gerekçe'))
                    ->required()
                    ->maxLength(255)
                    ->rows(3),
            ])
            ->visible(fn (Subscription $record): bool => $record->status !== SubscriptionStatus::Cancelled && SubscriptionResource::allows('manage'))
            ->authorize(fn (): bool => SubscriptionResource::allows('manage'))
            ->action(function (array $data, Subscription $record): void {
                $record->forceFill([
                    'status' => SubscriptionStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancel_reason' => trim((string) $data['cancel_reason']),
                    'paused_until' => null,
                ])->save();

                self::note($record, __('İptal edildi: :reason', ['reason' => trim((string) $data['cancel_reason'])]));
                SubscriptionCancelled::dispatch($record);

                Notification::make()->success()->title(__('Abonelik iptal edildi.'))->send();
            });
    }

    /** Who did it and when stays on the subscription: an internal note in the name of the signed-in user. */
    private static function note(Subscription $record, string $body): void
    {
        $record->adminNotes()->create(['user_id' => auth()->id(), 'body' => $body]);
    }
}
