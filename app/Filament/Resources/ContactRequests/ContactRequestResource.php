<?php

namespace App\Filament\Resources\ContactRequests;

use App\Enums\RequestStatus;
use App\Filament\Resources\ContactRequests\Pages\ListContactRequests;
use App\Filament\Resources\ContactRequests\Pages\ViewContactRequest;
use App\Filament\Resources\ContactRequests\Schemas\ContactRequestInfolist;
use App\Filament\Resources\ContactRequests\Tables\ContactRequestsTable;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\ContactRequest;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Contact form messages (TLP-2026-000184): read, answered from the team's
 * mailbox, moved through RequestStatus; never written or edited here.
 * docs/40-blueprints/contact-requests.md
 */
class ContactRequestResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = ContactRequest::class;

    /** In the search box the people and the sales come first. */
    protected static ?int $globalSearchSort = -10;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static ?int $navigationSort = 1;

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
        return __('İletişim Mesajı');
    }

    public static function getPluralModelLabel(): string
    {
        return __('İletişim Mesajları');
    }

    public static function getNavigationLabel(): string
    {
        return __('İletişim Mesajları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Destek');
    }

    public static function getNavigationBadge(): ?string
    {
        $waiting = ContactRequest::query()->where('status', RequestStatus::Received)->count();

        return $waiting > 0 ? number_text($waiting) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Yanıt bekleyen mesajlar');
    }

    /** @return list<string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'email', 'name'];
    }

    /** The number is lower case in the address and upper case in the table. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(strtoupper((string) $key), $modifyQuery);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ContactRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ContactRequestsTable::configure($table);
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
            'index' => ListContactRequests::route('/'),
            'view' => ViewContactRequest::route('/{record}'),
        ];
    }
}
