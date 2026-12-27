<?php

namespace App\Filament\Resources\GiftCards;

use App\Filament\Resources\GiftCards\Pages\EditGiftCard;
use App\Filament\Resources\GiftCards\Pages\ListGiftCards;
use App\Filament\Resources\GiftCards\Pages\ViewGiftCard;
use App\Filament\Resources\GiftCards\RelationManagers\TransactionsRelationManager;
use App\Filament\Resources\GiftCards\Schemas\GiftCardForm;
use App\Filament\Resources\GiftCards\Schemas\GiftCardInfolist;
use App\Filament\Resources\GiftCards\Tables\GiftCardsTable;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\GiftCard;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Digital gift cards: balance, movements, resend
 * (docs/40-blueprints/gift-cards.md). Cards are born from a purchase or a
 * refund as store credit, never in the panel.
 */
class GiftCardResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = GiftCard::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Hediye Kartı');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hediye Kartları');
    }

    public static function getNavigationLabel(): string
    {
        return __('Hediye Kartları');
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
            'update' => PanelRoles::ADMIN,
            'resend' => PanelRoles::STAFF,
            'toggle' => PanelRoles::ADMIN,
            'reissue' => PanelRoles::ADMIN,
            'refund' => PanelRoles::ADMIN,
        ];
    }

    /**
     * Where the card stands: the label and the badge colour.
     *
     * @return array{0: string, 1: string}
     */
    public static function status(GiftCard $card): array
    {
        return match (true) {
            $card->closed_at !== null => [__('Kapatıldı'), 'gray'],
            $card->isAwaitingPayment() => [__('Ödeme Bekleniyor'), 'warning'],
            ! $card->is_active => [__('Devre Dışı'), 'gray'],
            $card->is_expired => [__('Süresi Doldu'), 'danger'],
            $card->balance <= 0 => [__('Bakiyesi Bitti'), 'gray'],
            default => [__('Kullanılabilir'), 'success'],
        };
    }

    public static function form(Schema $schema): Schema
    {
        return GiftCardForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return GiftCardInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return GiftCardsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            TransactionsRelationManager::class,
            AdminNotesRelationManager::class,
        ];
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['code', 'recipient_name', 'recipient_email'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListGiftCards::route('/'),
            'view' => ViewGiftCard::route('/{record}'),
            'edit' => EditGiftCard::route('/{record}/edit'),
        ];
    }
}
