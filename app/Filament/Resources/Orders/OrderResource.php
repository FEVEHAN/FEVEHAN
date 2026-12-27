<?php

namespace App\Filament\Resources\Orders;

use App\Enums\OrderStatus;
use App\Filament\Resources\Orders\Pages\ListOrders;
use App\Filament\Resources\Orders\Pages\ViewOrder;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\Display;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\Order;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Orders: the list, the order page and every status action
 * (docs/40-blueprints/orders.md). Orders are not created or edited with a
 * form here; each change goes through App\Domain\Orders\OrderStatusTransitions.
 */
class OrderResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = Order::class;

    /** In the search box the people and the sales come first. */
    protected static ?int $globalSearchSort = -50;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $recordRouteKeyName = 'number';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('Sipariş');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Siparişler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Satış');
    }

    /** Orders waiting for the workshop. */
    public static function getNavigationBadge(): ?string
    {
        if (! static::allows('viewAny')) {
            return null;
        }

        $count = Order::query()->where('status', OrderStatus::Processing->value)->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Hazırlanacak siparişler');
    }

    /** The address carries the number in lower case (ord-2026-000318); the table keeps it upper case. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(mb_strtoupper(trim((string) $key)), $modifyQuery);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'email'];
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Order $record */
        return [
            __('Müşteri') => $record->customer_name,
            __('Tutar') => Display::money($record->grand_total),
            __('Durum') => $record->status_label,
        ];
    }

    /** @return Builder<Order> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->latest('placed_at');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'markPaid' => PanelRoles::STAFF,
            'process' => PanelRoles::STAFF,
            'ship' => PanelRoles::STAFF,
            'readyForPickup' => PanelRoles::STAFF,
            'reportCarrier' => PanelRoles::STAFF,
            'deliver' => PanelRoles::STAFF,
            'sendPaymentLink' => PanelRoles::STAFF,
            'issueInvoice' => PanelRoles::STAFF,
            'revealIdentity' => PanelRoles::STAFF,
            'updateOrder' => PanelRoles::STAFF,
            'cancel' => PanelRoles::ADMIN,
            'export' => PanelRoles::ADMIN,
            'refund' => PanelRoles::ADMIN,
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            AdminNotesRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOrders::route('/'),
            'view' => ViewOrder::route('/{record}'),
        ];
    }
}
