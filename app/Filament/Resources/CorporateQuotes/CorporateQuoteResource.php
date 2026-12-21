<?php

namespace App\Filament\Resources\CorporateQuotes;

use App\Enums\RequestStatus;
use App\Filament\Resources\CorporateQuotes\Pages\ListCorporateQuotes;
use App\Filament\Resources\CorporateQuotes\Pages\ViewCorporateQuote;
use App\Filament\Resources\CorporateQuotes\Schemas\CorporateQuoteInfolist;
use App\Filament\Resources\CorporateQuotes\Tables\CorporateQuotesTable;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\CorporateQuote;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Corporate gift quote requests (KRM-2026-000012): read, answered from the
 * team's mailbox, moved through RequestStatus; never written or edited here.
 * docs/40-blueprints/corporate-quotes.md
 */
class CorporateQuoteResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = CorporateQuote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static ?int $navigationSort = 4;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $recordRouteKeyName = 'number';

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'changeStatus' => PanelRoles::STAFF,
            'viewIpAddress' => PanelRoles::ADMIN,
            'delete' => PanelRoles::ADMIN,
            'deleteAny' => PanelRoles::ADMIN,
        ];
    }

    public static function getModelLabel(): string
    {
        return __('Kurumsal Teklif');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kurumsal Teklifler');
    }

    public static function getNavigationLabel(): string
    {
        return __('Kurumsal Teklifler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Destek');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = CorporateQuote::query()->where('status', RequestStatus::Received)->count();

        return $waiting > 0 ? number_text($waiting) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Yanıt bekleyen teklif istekleri');
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'company', 'email'];
    }

    /** The number is lower case in the address and upper case in the table. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(strtoupper((string) $key), $modifyQuery);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CorporateQuoteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CorporateQuotesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AdminNotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCorporateQuotes::route('/'),
            'view' => ViewCorporateQuote::route('/{record}'),
        ];
    }
}
