<?php

namespace App\Filament\Resources\StockAlerts;

use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Filament\Resources\StockAlerts\Pages\ListStockAlerts;
use App\Filament\Resources\StockAlerts\Tables\StockAlertsTable;
use App\Models\StockAlert;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * “Gelince Haber Ver” requests (docs/40-blueprints/stock-alerts.md): the
 * e-mail goes when the stock comes back (StockReplenished); the panel
 * only lists and removes requests.
 */
class StockAlertResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = StockAlert::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static ?int $navigationSort = 6;

    public static function getModelLabel(): string
    {
        return __('Stok Bildirimi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Stok Bildirimleri');
    }

    public static function getNavigationLabel(): string
    {
        return __('Stok Bildirimleri');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Müşteriler');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'delete' => PanelRoles::STAFF,
            'deleteAny' => PanelRoles::STAFF,
        ];
    }

    public static function table(Table $table): Table
    {
        return StockAlertsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockAlerts::route('/'),
        ];
    }
}
