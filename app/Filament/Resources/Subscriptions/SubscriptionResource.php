<?php

namespace App\Filament\Resources\Subscriptions;

use App\Filament\Resources\Shared\AdminNotesRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Filament\Resources\Subscriptions\Pages\ListSubscriptions;
use App\Filament\Resources\Subscriptions\Pages\ViewSubscription;
use App\Filament\Resources\Subscriptions\RelationManagers\OrdersRelationManager;
use App\Filament\Resources\Subscriptions\Schemas\SubscriptionInfolist;
use App\Filament\Resources\Subscriptions\Tables\SubscriptionsTable;
use App\Models\Subscription;
use BackedEnum;
use Closure;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Refill subscriptions (docs/40-blueprints/subscriptions.md): list, page
 * and the state actions; addressed by number (/admin/subscriptions/abn-2026-000012).
 */
class SubscriptionResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPath;

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('Abonelik');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Abonelikler');
    }

    public static function getNavigationLabel(): string
    {
        return __('Abonelikler');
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
            'manage' => PanelRoles::ADMIN,
        ];
    }

    /** The address carries the number in lower case; the column holds it in upper case. */
    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        return parent::resolveRecordRouteBinding(mb_strtoupper((string) $key), $modifyQuery);
    }

    /** "Amber ve Sedir Dolumu · 250 ml". */
    public static function productText(Subscription $subscription): string
    {
        $variant = $subscription->variant;

        if ($variant === null) {
            return __('Yok');
        }

        return trim(($variant->product?->name ?? '').' · '.$variant->label, ' ·');
    }

    public static function infolist(Schema $schema): Schema
    {
        return SubscriptionInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return SubscriptionsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            OrdersRelationManager::class,
            AdminNotesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSubscriptions::route('/'),
            'view' => ViewSubscription::route('/{record}'),
        ];
    }
}
