<?php

namespace App\Filament\Resources\Scents;

use App\Filament\Resources\Scents\Pages\CreateScent;
use App\Filament\Resources\Scents\Pages\EditScent;
use App\Filament\Resources\Scents\Pages\ListScents;
use App\Filament\Resources\Scents\Pages\ViewScent;
use App\Filament\Resources\Scents\Schemas\ScentForm;
use App\Filament\Resources\Scents\Schemas\ScentInfolist;
use App\Filament\Resources\Scents\Tables\ScentsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\ProductsRelationManager;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Product;
use App\Models\Scent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Scents (docs/40-blueprints/scents.md): one scent across its formats
 * (candle, diffuser, spray, refill), with its own page at the root
 * (/amber-ve-sedir-kokusu/).
 */
class ScentResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = Scent::class;

    protected static ?string $slug = 'scent-collections';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    protected static ?int $navigationSort = 5;

    public static function getModelLabel(): string
    {
        return __('Koku Koleksiyonu');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Koku Koleksiyonları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Scent ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    public static function deletionBlocker(Model $scent): ?string
    {
        return Product::query()->where('scent_id', $scent->getKey())->exists()
            ? __('Bu koleksiyonun ürünleri var; önce ürünleri başka bir koleksiyona bağlayın.')
            : null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return ScentForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ScentInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ScentsTable::configure($table);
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
            'index' => ListScents::route('/'),
            'create' => CreateScent::route('/create'),
            'view' => ViewScent::route('/{record}'),
            'edit' => EditScent::route('/{record}/edit'),
        ];
    }
}
