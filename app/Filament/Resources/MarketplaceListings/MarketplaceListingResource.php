<?php

namespace App\Filament\Resources\MarketplaceListings;

use App\Domain\Marketplace\MarketplaceManager;
use App\Filament\Resources\MarketplaceListings\Pages\CreateMarketplaceListing;
use App\Filament\Resources\MarketplaceListings\Pages\EditMarketplaceListing;
use App\Filament\Resources\MarketplaceListings\Pages\ListMarketplaceListings;
use App\Filament\Resources\MarketplaceListings\Schemas\MarketplaceListingForm;
use App\Filament\Resources\MarketplaceListings\Tables\MarketplaceListingsTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\PanelRoles;
use App\Models\MarketplaceListing;
use App\Models\ProductVariant;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Marketplace listings (docs/40-blueprints/marketplace-listings.md): which
 * size is sold on which marketplace under which barcode. The shop's stock
 * and price are pushed out every 15 minutes (marketplace:sync) or at once
 * from here; orders from marketplaces are not taken in.
 */
class MarketplaceListingResource extends Resource
{
    use AuthorizesByRole;

    protected static ?string $model = MarketplaceListing::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?int $navigationSort = 7;

    public static function getModelLabel(): string
    {
        return __('Pazaryeri Ürünü');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Pazaryeri Ürünleri');
    }

    public static function getNavigationLabel(): string
    {
        return __('Pazaryerleri');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    protected static function roleAbilities(): array
    {
        return [
            'viewAny' => PanelRoles::STAFF,
            'view' => PanelRoles::STAFF,
            'create' => PanelRoles::ADMIN,
            'update' => PanelRoles::ADMIN,
            'delete' => PanelRoles::ADMIN,
            'deleteAny' => PanelRoles::ADMIN,
            'sync' => PanelRoles::STAFF,
        ];
    }

    /** “Trendyol · Amber ve Sedir · 220 g”. */
    public static function variantLabel(?ProductVariant $variant): string
    {
        return $variant === null ? '' : trim($variant->product?->name.' · '.$variant->name.' ('.$variant->sku.')');
    }

    /**
     * Whether the marketplace has a live connection.
     *
     * @return array{0: string, 1: string} label, badge colour
     */
    public static function connection(string $channel): array
    {
        return app(MarketplaceManager::class)->connected($channel)
            ? [__('Bağlı'), 'success']
            : [__('Bağlı Değil'), 'gray'];
    }

    public static function form(Schema $schema): Schema
    {
        return MarketplaceListingForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MarketplaceListingsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMarketplaceListings::route('/'),
            'create' => CreateMarketplaceListing::route('/create'),
            'edit' => EditMarketplaceListing::route('/{record}/edit'),
        ];
    }
}
