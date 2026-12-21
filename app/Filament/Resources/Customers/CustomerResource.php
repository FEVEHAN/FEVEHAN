<?php

namespace App\Filament\Resources\Customers;

use App\Enums\UserRole;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\Pages\ViewCustomer;
use App\Filament\Resources\Customers\RelationManagers\AddressesRelationManager;
use App\Filament\Resources\Customers\RelationManagers\CouponsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Customers\RelationManagers\PointEntriesRelationManager;
use App\Filament\Resources\Customers\Schemas\CustomerForm;
use App\Filament\Resources\Customers\Schemas\CustomerInfolist;
use App\Filament\Resources\Customers\Tables\CustomersTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\User;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Customers: profile, addresses, orders, points, coupons, consents and
 * notes (docs/40-blueprints/customers.md). Only accounts with the customer
 * role; the panel's own users are in AdminResource.
 */
class CustomerResource extends Resource
{
    use AuthorizesByRole;
    use ResolvesRecordsBySlug {
        resolveRecordRouteBinding as resolveByAddress;
    }

    protected static ?string $model = User::class;

    /** In the search box the people and the sales come first. */
    protected static ?int $globalSearchSort = -40;

    protected static ?string $slug = 'customers';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $recordTitleAttribute = 'full_name';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('Müşteri');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Müşteriler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    /** Readable addresses: /admin/customers/MUS-2026-000012. */
    protected static function recordAddressColumns(): array
    {
        return ['customer_number'];
    }

    /** The number is upper case in the table and may arrive in lower case, like the orders' (mus-2026-000012). */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return static::resolveByAddress(ctype_digit((string) $key) ? $key : mb_strtoupper(trim((string) $key)), $modifyQuery);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->where('role', UserRole::Customer->value)
            ->where('is_admin', false);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['customer_number', 'email', 'first_name', 'last_name', 'phone'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var User $record */
        return [
            __('Müşteri No') => (string) $record->customer_number,
            __('E-posta') => $record->email,
        ];
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'update' => PanelRoles::STAFF,
            'withdrawConsent' => PanelRoles::STAFF,
            'adjustPoints' => PanelRoles::ADMIN,
            'export' => PanelRoles::ADMIN,
            'assignCoupon' => PanelRoles::ADMIN,
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CustomerInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            OrdersRelationManager::class,
            PointEntriesRelationManager::class,
            CouponsRelationManager::class,
            AddressesRelationManager::class,
            AdminNotesRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
