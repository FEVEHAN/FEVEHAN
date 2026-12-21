<?php

namespace App\Filament\Resources\ContactRequests\Actions;

use App\Enums\RequestStatus;
use App\Models\AdminNote;
use App\Models\ContactRequest;
use App\Models\CorporateQuote;
use App\Models\FormSubmission;
use App\Models\KvkkRequest;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

/**
 * The status moves of the inbox records (contact messages, corporate
 * quotes, KVKK applications, form submissions; RequestStatus):
 *
 *     received ─(start)→ in_progress ─(answer)→ answered ─(close)→ closed
 *         └───────────── answer ─────────────┘        └─(reopen)→ in_progress
 *
 * Each move is written to the record's notes (who, when, from what to
 * what). The customer gets no e-mail: the answer itself goes from the
 * team's mailbox. docs/40-blueprints/contact-requests.md › Eylemler.
 */
final class RequestStatusActions
{
    public const SUMMARY_LIMIT = 2000;

    /**
     * The four moves for a resource's table row or view page.
     *
     * @param  class-string<resource>  $resource  asked allows('changeStatus')
     * @return list<Action>
     */
    public static function make(string $resource, bool $summaryRequired = false): array
    {
        return [
            self::start($resource),
            self::answer($resource, $summaryRequired),
            self::close($resource),
            self::reopen($resource),
        ];
    }

    /** @param  class-string<resource>  $resource */
    public static function start(string $resource): Action
    {
        return Action::make('startRequest')
            ->label(__('İncelemeye Al'))
            ->icon(Heroicon::OutlinedMagnifyingGlass)
            ->color('info')
            ->authorize(fn (): bool => $resource::allows('changeStatus'))
            ->visible(fn (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record): bool => $record->status === RequestStatus::Received)
            ->action(function (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record, Action $action, Component $livewire): void {
                self::move($record, [RequestStatus::Received], RequestStatus::InProgress);
                $livewire->dispatch('admin-notes-updated');
                $action->success();
            })
            ->successNotificationTitle(__('Kayıt incelemeye alındı.'));
    }

    /** @param  class-string<resource>  $resource */
    public static function answer(string $resource, bool $summaryRequired = false): Action
    {
        return Action::make('answerRequest')
            ->label(__('Yanıtlandı'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->authorize(fn (): bool => $resource::allows('changeStatus'))
            ->visible(fn (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record): bool => in_array($record->status, [RequestStatus::Received, RequestStatus::InProgress], true))
            ->modalHeading(__('Yanıtlandı Olarak İşaretle'))
            ->modalDescription($summaryRequired
                ? __('Yanıtın özetini ve hangi yolla gönderildiğini yazın; özet kayıtta saklanır.')
                : __('İsterseniz verdiğiniz yanıtın özetini yazın; özet notlarda saklanır.'))
            ->schema([
                Textarea::make('summary')
                    ->label(__('Yanıt Özeti'))
                    ->rows(4)
                    ->required($summaryRequired)
                    ->maxLength(self::SUMMARY_LIMIT),
            ])
            ->action(function (array $data, ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record, Action $action, Component $livewire): void {
                $summary = trim((string) ($data['summary'] ?? ''));

                self::move($record, [RequestStatus::Received, RequestStatus::InProgress], RequestStatus::Answered, $summary);
                $livewire->dispatch('admin-notes-updated');
                $action->success();
            })
            ->successNotificationTitle(__('Kayıt yanıtlandı olarak işaretlendi.'));
    }

    /** @param  class-string<resource>  $resource */
    public static function close(string $resource): Action
    {
        return Action::make('closeRequest')
            ->label(__('Kapat'))
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->authorize(fn (): bool => $resource::allows('changeStatus'))
            ->visible(fn (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record): bool => $record->status !== RequestStatus::Closed)
            ->requiresConfirmation()
            ->modalHeading(__('Kaydı Kapat'))
            ->modalDescription(__('Kapatılan kayıt açık kayıtlar listesinden çıkar; gerekirse yeniden açabilirsiniz.'))
            ->action(function (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record, Action $action, Component $livewire): void {
                self::move($record, [RequestStatus::Received, RequestStatus::InProgress, RequestStatus::Answered], RequestStatus::Closed);
                $livewire->dispatch('admin-notes-updated');
                $action->success();
            })
            ->successNotificationTitle(__('Kayıt kapatıldı.'));
    }

    /** @param  class-string<resource>  $resource */
    public static function reopen(string $resource): Action
    {
        return Action::make('reopenRequest')
            ->label(__('Yeniden Aç'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('warning')
            ->authorize(fn (): bool => $resource::allows('changeStatus'))
            ->visible(fn (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record): bool => in_array($record->status, [RequestStatus::Answered, RequestStatus::Closed], true))
            ->action(function (ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record, Action $action, Component $livewire): void {
                self::move($record, [RequestStatus::Answered, RequestStatus::Closed], RequestStatus::InProgress);
                $livewire->dispatch('admin-notes-updated');
                $action->success();
            })
            ->successNotificationTitle(__('Kayıt yeniden açıldı.'));
    }

    /**
     * Moves the record when its current status allows it (checked again on
     * the server: the button may be stale) and writes the note.
     *
     * @param  list<RequestStatus>  $from
     */
    public static function move(ContactRequest|CorporateQuote|KvkkRequest|FormSubmission $record, array $from, RequestStatus $to, ?string $summary = null): void
    {
        DB::transaction(function () use ($record, $from, $to, $summary): void {
            $record->refresh();
            $previous = $record->status;

            if (! in_array($previous, $from, true)) {
                return;
            }

            $record->status = $to;

            if ($to === RequestStatus::Answered) {
                $record->answered_at = now();
            }

            $record->save();

            $body = __('Durum: :from → :to.', ['from' => $previous->label(), 'to' => $to->label()]);

            if (filled($summary)) {
                $body .= "\n".__('Yanıt özeti: :summary', ['summary' => $summary]);
            }

            AdminNote::query()->create([
                'notable_type' => $record->getMorphClass(),
                'notable_id' => $record->getKey(),
                'user_id' => auth()->id(),
                'body' => $body,
            ]);
        });
    }
}
