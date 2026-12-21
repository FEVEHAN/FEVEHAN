<?php

namespace App\Filament\Resources\ScentFamilies;

use App\Filament\Resources\ScentFamilies\Pages\CreateScentFamily;
use App\Filament\Resources\ScentFamilies\Pages\EditScentFamily;
use App\Filament\Resources\ScentFamilies\Pages\ListScentFamilies;
use App\Filament\Resources\ScentFamilies\Pages\ViewScentFamily;
use App\Filament\Resources\ScentFamilies\Schemas\ScentFamilyForm;
use App\Filament\Resources\ScentFamilies\Schemas\ScentFamilyInfolist;
use App\Filament\Resources\ScentFamilies\Tables\ScentFamiliesTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Scent families (docs/40-blueprints/scent-families.md): woody, floral …;
 * the key is the listing filter's value, so it does not change once set.
 * Addressed like the storefront page: /admin/scents/odunsu/edit.
 */
class ScentFamilyResource extends Resource
{
    use AuthorizesByRole, ResolvesRecordsBySlug;

    protected static ?string $model = ScentFamily::class;

    protected static ?string $slug = 'scents';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSwatch;

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('Koku');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Kokular');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof ScentFamily ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    public static function deletionBlocker(Model $family): ?string
    {
        $used = Product::query()->where('scent_family_id', $family->getKey())->exists()
            || ScentNote::query()->where('scent_family_id', $family->getKey())->exists();

        return $used ? __('Bu aileye bağlı ürün ya da nota var; önce onları başka bir aileye taşıyın.') : null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return ScentFamilyForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ScentFamilyInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ScentFamiliesTable::configure($table);
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['key'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScentFamilies::route('/'),
            'create' => CreateScentFamily::route('/create'),
            'view' => ViewScentFamily::route('/{record}'),
            'edit' => EditScentFamily::route('/{record}/edit'),
        ];
    }
}
