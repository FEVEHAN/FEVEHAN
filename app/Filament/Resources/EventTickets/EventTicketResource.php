<?php

namespace App\Filament\Resources\EventTickets;

use App\Filament\Resources\EventTickets\Pages\ListEventTickets;
use App\Filament\Resources\EventTickets\Tables\EventTicketsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\EventTicket;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Event and workshop tickets (docs/40-blueprints/event-tickets.md): one row
 * per seat sold. The door checks a code in (“Bilet Kontrolü”); a ticket
 * read by mistake is taken back, a seat given up is cancelled. Tickets are
 * born from a paid order, never in the panel.
 */
class EventTicketResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = EventTicket::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTicket;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('Etkinlik Bileti');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Etkinlik Biletleri');
    }

    public static function getNavigationLabel(): string
    {
        return __('Etkinlik Biletleri');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Satış');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'checkIn' => PanelRoles::STAFF,
            'cancel' => PanelRoles::ADMIN,
        ];
    }

    /**
     * Where the ticket stands: the label and the badge colour.
     *
     * @return array{0: string, 1: string}
     */
    public static function status(EventTicket $ticket): array
    {
        return match (true) {
            $ticket->cancelled_at !== null => [__('İptal Edildi'), 'danger'],
            $ticket->issued_at === null => [__('Ödeme Bekliyor'), 'gray'],
            $ticket->checked_in_at !== null => [__('Giriş Yaptı'), 'info'],
            default => [__('Geçerli'), 'success'],
        };
    }

    public static function table(Table $table): Table
    {
        return EventTicketsTable::configure($table);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'holder_name'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEventTickets::route('/'),
        ];
    }
}
