<?php

namespace App\Filament\Resources\ReturnRequests;

use App\Filament\Resources\ReturnRequests\Pages\ListReturnRequests;
use App\Filament\Resources\ReturnRequests\Pages\ViewReturnRequest;
use App\Filament\Resources\ReturnRequests\Schemas\ReturnRequestInfolist;
use App\Filament\Resources\ReturnRequests\Tables\ReturnRequestsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\ReturnRequest;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Returns: the list, the return page and its moves
 * (docs/40-blueprints/return-requests.md). Customers open returns; the
 * team approves, receives, refunds, exchanges or rejects them through
 * App\Domain\Orders\OrderStatusTransitions.
 */
class ReturnRequestResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = ReturnRequest::class;

    /** In the search box the people and the sales come first. */
    protected static ?int $globalSearchSort = -30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowUturnLeft;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $recordRouteKeyName = 'number';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('İade Talebi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('İade Talepleri');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Satış');
    }

    /** Returns still being handled. */
    public static function getNavigationBadge(): ?string
    {
        if (! static::allows('viewAny')) {
            return null;
        }

        $count = ReturnRequest::query()->open()->count();

        return $count > 0 ? number_text($count) : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return __('Açık iade talepleri');
    }

    /** The address carries the number in lower case (iad-2026-000045). */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(mb_strtoupper(trim((string) $key)), $modifyQuery);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['number', 'return_code'];
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'approve' => PanelRoles::STAFF,
            'renewCode' => PanelRoles::STAFF,
            'markArrived' => PanelRoles::STAFF,
            'shipExchange' => PanelRoles::STAFF,
            'reject' => PanelRoles::STAFF,
            'cancel' => PanelRoles::STAFF,
            'downloadPhoto' => PanelRoles::STAFF,
            'refund' => PanelRoles::ADMIN,
            'export' => PanelRoles::ADMIN,
        ];
    }

    public static function infolist(Schema $schema): Schema
    {
        return ReturnRequestInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReturnRequestsTable::configure($table);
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
            'index' => ListReturnRequests::route('/'),
            'view' => ViewReturnRequest::route('/{record}'),
        ];
    }
}
