<?php

namespace App\Filament\Resources\FormSubmissions\Actions;

use App\Domain\Loyalty\LoyaltyService;
use App\Enums\FormType;
use App\Enums\PointEntryType;
use App\Enums\RequestStatus;
use App\Filament\Resources\ContactRequests\Actions\RequestStatusActions;
use App\Filament\Resources\FormSubmissions\FormSubmissionResource;
use App\Models\FormSubmission;
use App\Models\PointEntry;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/**
 * "Boş Kap Gönder" (docs/30-operations/50-loyalty.md): the jars that came
 * to the workshop and were checked. The count is typed here; each jar is
 * worth loyalty.container points, written to the customer once for the
 * request; the request is marked answered with the count as its summary.
 */
final class JarsReceivedAction
{
    public static function make(): Action
    {
        return Action::make('jarsReceived')
            ->label(__('Kaplar Kontrol Edildi'))
            ->icon(Heroicon::OutlinedGift)
            ->color('success')
            ->authorize(fn (): bool => FormSubmissionResource::allows('changeStatus'))
            ->visible(fn (FormSubmission $record): bool => $record->type === FormType::EmptyJars
                && $record->user_id !== null
                && $record->status !== RequestStatus::Closed
                && ! self::rewarded($record))
            ->modalHeading(__('Boş Kapları Puanla'))
            ->modalDescription(__('Atölyede kontrol edilen kap sayısını yazın; her kap için :points puan müşterinin hesabına yazılır.', ['points' => config('loyalty.container')]))
            ->modalSubmitActionLabel(__('Puanları Yaz'))
            ->schema([
                TextInput::make('jars')
                    ->label(__('Kontrol Edilen Kap'))
                    ->numeric()
                    ->integer()
                    ->required()
                    ->minValue(1)
                    ->maxValue(100),
            ])
            ->action(function (array $data, FormSubmission $record, Component $livewire): void {
                $jars = (int) $data['jars'];
                $points = app(LoyaltyService::class)->awardContainers($record->user, $jars, $record);

                RequestStatusActions::move(
                    $record,
                    [RequestStatus::Received, RequestStatus::InProgress],
                    RequestStatus::Answered,
                    trans_choice(':jars kap kontrol edildi; :points puan yazıldı.', $jars, ['jars' => $jars, 'points' => $points]),
                );
                $livewire->dispatch('admin-notes-updated');

                Notification::make()->success()->title(__(':points puan müşterinin hesabına yazıldı.', ['points' => $points]))->send();
            });
    }

    /** The request has been paid out already: its points are in the customer's ledger. */
    private static function rewarded(FormSubmission $record): bool
    {
        return PointEntry::query()
            ->where('type', PointEntryType::Container)
            ->where('idempotency_key', 'container:'.$record->getMorphClass().':'.$record->getKey())
            ->exists();
    }
}
