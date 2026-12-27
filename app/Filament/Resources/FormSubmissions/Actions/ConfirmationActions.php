<?php

namespace App\Filament\Resources\FormSubmissions\Actions;

use App\Domain\Notifications\Notifier;
use App\Enums\FormType;
use App\Enums\RequestStatus;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Mail\AppointmentConfirmed;
use App\Mail\EventConfirmed;
use App\Mail\ShopMailable;
use App\Models\FormSubmission;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Livewire\Component;

/**
 * What the team agreed with the applicant, sent as an e-mail: the visit's
 * day and place (Mekân Kokulandırma) or the event order's delivery day and
 * quantity (Düğün ve Özel Günler). The request is marked answered with the
 * same words as its summary; sending again after a change is allowed.
 */
final class ConfirmationActions
{
    /** @return array<int, Action> */
    public static function make(): array
    {
        return [self::appointment(), self::event()];
    }

    private static function appointment(): Action
    {
        return self::action('confirmAppointment', FormType::SpaceScenting)
            ->label(__('Randevu Ver'))
            ->icon(Heroicon::OutlinedCalendarDays)
            ->modalHeading(__('Keşif Randevusu'))
            ->schema([
                DateTimePicker::make('at')->label(__('Gün ve Saat'))->native(false)->seconds(false)->displayFormat('d.m.Y H:i')->minDate(now())->required(),
                TextInput::make('place')->label(__('Yer'))->maxLength(200)->required(),
                self::note(),
            ])
            ->action(fn (array $data, FormSubmission $record, Component $livewire) => self::send(
                $record,
                $livewire,
                'appointment-confirmed',
                new AppointmentConfirmed($record, Carbon::parse($data['at']), trim($data['place']), $data['note'] ?? null),
                __('Randevu: :date, :place', ['date' => date_text(Carbon::parse($data['at'])).', '.Carbon::parse($data['at'])->format('H:i'), 'place' => trim($data['place'])]),
            ));
    }

    private static function event(): Action
    {
        return self::action('confirmEvent', FormType::Events)
            ->label(__('Etkinliği Onayla'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->modalHeading(__('Etkinlik Siparişini Onayla'))
            ->fillForm(fn (FormSubmission $record): array => ['quantity' => data_get($record->data, 'quantity')])
            ->schema([
                DatePicker::make('deliver_on')->label(__('Teslim Tarihi'))->native(false)->displayFormat('d.m.Y')->minDate(today())
                    ->maxDate(fn (FormSubmission $record): ?string => data_get($record->data, 'event_date'))->required(),
                TextInput::make('quantity')->label(__('Adet'))->integer()->minValue(1)->maxValue(100000)->required(),
                self::note(),
            ])
            ->action(fn (array $data, FormSubmission $record, Component $livewire) => self::send(
                $record,
                $livewire,
                'event-confirmed',
                new EventConfirmed($record, Carbon::parse($data['deliver_on']), (int) $data['quantity'], $data['note'] ?? null),
                trans_choice('Etkinlik onaylandı: :count adet, teslim :date', (int) $data['quantity'], ['count' => number_text((int) $data['quantity']), 'date' => date_text(Carbon::parse($data['deliver_on']))]),
            ));
    }

    private static function action(string $name, FormType $type): Action
    {
        return Action::make($name)
            ->color('success')
            ->authorize(fn (): bool => FormSubmissionResource::allows('changeStatus'))
            ->visible(fn (FormSubmission $record): bool => $record->type === $type && filled($record->email) && $record->status !== RequestStatus::Closed)
            ->modalDescription(fn (FormSubmission $record): string => __(':email adresine onay e-postası gider.', ['email' => $record->email]))
            ->modalSubmitActionLabel(__('Onayla ve Gönder'));
    }

    private static function note(): Textarea
    {
        return Textarea::make('note')->label(__('Müşteriye Not'))->rows(3)->maxLength(600);
    }

    private static function send(FormSubmission $record, Component $livewire, string $template, ShopMailable $mail, string $summary): void
    {
        $log = app(Notifier::class)->send($template, (string) $record->email, $mail, $record->user, $template.':'.$record->getKey().':'.now()->format('YmdHis'));

        if (! Notifier::queued($log)) {
            Notification::make()->danger()->title(__('E-posta gönderilemedi. E-posta adresini kontrol edin.'))->send();

            return;
        }

        RequestStatusActions::move($record, [RequestStatus::Received, RequestStatus::InProgress, RequestStatus::Answered], RequestStatus::Answered, $summary);
        $livewire->dispatch('admin-notes-updated');

        Notification::make()->success()->title(__('Onay e-postası gönderildi.'))->send();
    }
}
