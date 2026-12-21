<?php

namespace App\Filament\Resources\EventTickets\Pages;

use App\Domain\Tickets\Tickets;
use App\Filament\Resources\EventTickets\EventTicketResource;
use App\Filament\Resources\Shared\Display;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;

class ListEventTickets extends ListRecords
{
    protected static string $resource = EventTicketResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('checkIn')
                ->label(__('Bilet Kontrolü'))
                ->icon(Heroicon::OutlinedQrCode)
                ->modalHeading(__('Bilet Kontrolü'))
                ->modalDescription(__('Biletteki kodu yazın ya da karekod okuyucuyla okutun; geçerliyse girişi işlenir.'))
                ->modalSubmitActionLabel(__('Girişi İşle'))
                ->schema([
                    View::make('filament.components.ticket-scanner'),
                    TextInput::make('code')
                        ->label(__('Bilet Kodu'))
                        ->required()
                        ->autofocus()
                        ->maxLength(20),
                ])
                ->visible(fn (): bool => EventTicketResource::allows('checkIn'))
                ->authorize(fn (): bool => EventTicketResource::allows('checkIn'))
                ->action(function (array $data): void {
                    ['result' => $result, 'ticket' => $ticket] = app(Tickets::class)->checkIn((string) $data['code'], auth()->user());

                    $notification = Notification::make()->title(match ($result) {
                        'ok' => __('Giriş işlendi: :event.', ['event' => $ticket->product?->name]),
                        'used' => __('Bu bilet :moment okutulmuş.', ['moment' => Display::dateTime($ticket->checked_in_at)]),
                        'cancelled' => __('Bu bilet iptal edilmiş.'),
                        'unpaid' => __('Bu biletin ödemesi henüz alınmadı.'),
                        default => __('Bu kodla bir bilet bulunamadı.'),
                    });

                    $result === 'ok' ? $notification->success()->send() : $notification->danger()->send();
                }),
        ];
    }
}
