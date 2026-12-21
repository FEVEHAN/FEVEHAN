<?php

namespace App\Filament\Resources\Products;

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\QuestionsRelationManager;
use App\Filament\Resources\Products\RelationManagers\ReviewsRelationManager;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductInfolist;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Product;
use App\Support\Format;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Products (docs/40-blueprints/products.md): one scent in one format with
 * its sizes, photos and note pyramid. Addressed by the Turkish slug:
 * /admin/products/amber-ve-sedir/edit.
 */
class ProductResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug;

    protected static ?string $model = Product::class;

    /** In the search box the people and the sales come first. */
    protected static ?int $globalSearchSort = -20;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?int $navigationSort = 1;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('Ürün');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Ürünler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Product ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['search_text', 'variants.sku'];
    }

    /** @return Builder<Product> */
    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->with('variants');
    }

    /** @return array<string, string> */
    public static function getGlobalSearchResultDetails(Model $record): array
    {
        /** @var Product $record */
        return array_filter([
            __('Tür') => $record->kind_label,
            __('Fiyat') => $record->price !== null ? money($record->price) : null,
            __('Durum') => $record->status->label(),
        ]);
    }

    /** The search box's words, as the product's search text keeps them. */
    public static function searchTerm(string $search): string
    {
        return Format::lower(trim($search));
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProductInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ReviewsRelationManager::class,
            QuestionsRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'view' => ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
