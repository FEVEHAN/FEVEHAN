<?php

namespace App\Filament\Resources\ScentNotes;

use App\Filament\Resources\ScentNotes\Pages\CreateScentNote;
use App\Filament\Resources\ScentNotes\Pages\EditScentNote;
use App\Filament\Resources\ScentNotes\Pages\ListScentNotes;
use App\Filament\Resources\ScentNotes\Pages\ViewScentNote;
use App\Filament\Resources\ScentNotes\Schemas\ScentNoteForm;
use App\Filament\Resources\ScentNotes\Schemas\ScentNoteInfolist;
use App\Filament\Resources\ScentNotes\Tables\ScentNotesTable;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\ScentNote;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Scent notes (docs/40-blueprints/scent-notes.md): bergamot, cedar …, with
 * the long note page (/<slug>/) when its content is written.
 */
class ScentNoteResource extends Resource
{
    use AuthorizesByRole, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = ScentNote::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('Koku Notası');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Koku Notaları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('Katalog');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof ScentNote ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    public static function deletionBlocker(Model $note): ?string
    {
        return DB::table('product_scent_note')->where('scent_note_id', $note->getKey())->exists()
            ? __('Bu nota ürünlerde kullanılıyor; önce ürünlerin nota piramidinden çıkarın.')
            : null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return ScentNoteForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ScentNoteInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ScentNotesTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScentNotes::route('/'),
            'create' => CreateScentNote::route('/create'),
            'view' => ViewScentNote::route('/{record}'),
            'edit' => EditScentNote::route('/{record}/edit'),
        ];
    }
}
