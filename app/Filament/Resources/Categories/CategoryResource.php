<?php

namespace App\Filament\Resources\Categories;

use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\Categories\Pages\ViewCategory;
use App\Filament\Resources\Categories\Schemas\CategoryForm;
use App\Filament\Resources\Categories\Schemas\CategoryInfolist;
use App\Filament\Resources\Categories\Tables\CategoriesTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\ProductsRelationManager;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Category;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Categories (docs/40-blueprints/categories.md): a root (Mum) and its
 * subcategories one level under (Kokulu Mum), with the category page's
 * guide and questions.
 */
class CategoryResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFolder;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Kategori');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kategoriler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Category ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    /** Why a category cannot go: its products or its subcategories would lose it. */
    public static function deletionBlocker(Model $category): ?string
    {
        if (Product::query()->where('category_id', $category->getKey())->exists()) {
            return __('Bu kategoride ürün var; önce ürünleri başka bir kategoriye taşıyın.');
        }

        if (Category::query()->where('parent_id', $category->getKey())->exists()) {
            return __('Bu kategorinin alt kategorileri var; önce onları taşıyın ya da silin.');
        }

        return null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return CategoryForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return CategoryInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CategoriesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ProductsRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCategories::route('/'),
            'create' => CreateCategory::route('/create'),
            'view' => ViewCategory::route('/{record}'),
            'edit' => EditCategory::route('/{record}/edit'),
        ];
    }
}
