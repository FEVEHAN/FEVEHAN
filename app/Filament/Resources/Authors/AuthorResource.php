<?php

namespace App\Filament\Resources\Authors;

use App\Domain\Media\ImageVariants;
use App\Filament\Resources\Authors\Pages\CreateAuthor;
use App\Filament\Resources\Authors\Pages\EditAuthor;
use App\Filament\Resources\Authors\Pages\ListAuthors;
use App\Filament\Resources\Authors\Pages\ViewAuthor;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\PostsRelationManager;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\Fields;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Filament\Support\StorefrontAction;
use App\Filament\Support\Trash;
use App\Models\Author;
use App\Models\BlogPost;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;

/**
 * Blog authors (docs/40-blueprints/authors.md): a person or the team
 * (with its members), at /blog/<slug>/.
 */
class AuthorResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = Author::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserCircle;

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('Yazar');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Yazarlar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('İçerik');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Author ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    public static function deletionBlocker(Model $author): ?string
    {
        return BlogPost::query()->where('author_id', $author->getKey())->exists()
            ? __('Bu yazarın yazıları var; önce yazıları başka bir yazara verin.')
            : null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Yazar'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    Fields::nameAndSlug(Author::class, __('Ad'), 80),
                    Fields::translatableText('role', __('Görevi'), 120),
                    Fields::translatableTextarea('bio', __('Biyografi'), 1500, 4),
                    FileUpload::make('avatar')
                        ->label(__('Görsel'))
                        ->disk(ImageVariants::DISK)
                        ->directory('authors')
                        ->image()
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                        ->maxSize(10240)
                        ->rule(Rule::dimensions()->minWidth(400)->minHeight(400))
                        ->validationMessages(['dimensions' => __('Görsel en az 400 × 400 piksel olmalı.')])
                        ->imageEditor()
                        ->imageEditorAspectRatioOptions(['1:1'])
                        ->circleCropper()
                        ->preventFilePathTampering()
                        ->helperText(__('En az 400 × 400 piksel; küçük boyları kuyrukta üretilir.')),
                    TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                    Fields::shape(),
                    Fields::tone(),
                ]),
            Section::make(__('Ekip'))
                ->description(__('Yazar bir ekipse üyeleri; ekip sayfasında listelenir.'))
                ->collapsible()
                ->columnSpanFull()
                ->schema([
                    Fields::localeTabs('members', fn (string $locale): array => [
                        Repeater::make("members.{$locale}")
                            ->hiddenLabel()
                            ->schema([
                                TextInput::make('name')->label(__('Ad'))->required()->maxLength(80),
                                TextInput::make('role')->label(__('Görevi'))->maxLength(120),
                                Textarea::make('text')->label(__('Metin'))->rows(2)->maxLength(400),
                            ])
                            ->table([
                                TableColumn::make(__('Ad'))->markAsRequired(),
                                TableColumn::make(__('Görevi')),
                                TableColumn::make(__('Metin')),
                            ])
                            ->compact()
                            ->reorderable()
                            ->defaultItems(0)
                            ->addActionLabel(__('Üye Ekle')),
                    ]),
                ]),
            Fields::seo()->columnSpanFull(),
        ]);
    }

    /**
     * Members without empty rows; a language with none goes.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function prepare(array $data): array
    {
        if (array_key_exists('members', $data)) {
            $members = [];

            foreach ((array) $data['members'] as $locale => $rows) {
                $members[$locale] = array_values(array_filter(array_map(fn (mixed $row): array => [
                    'name' => trim((string) data_get($row, 'name', '')),
                    'role' => trim((string) data_get($row, 'role', '')),
                    'text' => trim((string) data_get($row, 'text', '')),
                ], (array) $rows), fn (array $row): bool => $row['name'] !== ''));
            }

            $data['members'] = array_filter($members) ?: null;
        }

        return $data;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Yazar'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    ImageEntry::make('avatar')
                        ->label(__('Görsel'))
                        ->state(fn (Author $record): ?string => filled($record->avatar) ? ImageVariants::previewUrl($record->avatar, 160) : null)
                        ->circular()
                        ->imageHeight(80)
                        ->placeholder(__('Yok')),
                    TextEntry::make('name_tr')->label(__('Ad'))->state(fn (Author $record): string => (string) $record->translate('name', 'tr')),
                    TextEntry::make('role')->label(__('Görevi'))->placeholder(__('Yok')),
                    TextEntry::make('bio')->label(__('Biyografi'))->placeholder(__('Yok'))->columnSpanFull(),
                    TextEntry::make('members')
                        ->label(__('Ekip'))
                        ->state(fn (Author $record): array => array_column((array) ($record->getTranslations('members')['tr'] ?? []), 'name'))
                        ->badge()
                        ->color('gray')
                        ->placeholder(__('Yok')),
                    TextEntry::make('posts')->label(__('Yazı'))->state(fn (Author $record): int => $record->posts()->count()),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('posts'))
            ->defaultSort('sort')
            ->reorderable('sort')
            ->paginated(false)
            ->columns([
                ImageColumn::make('avatar')
                    ->label(__('Görsel'))
                    ->state(fn (Author $record): ?string => filled($record->avatar) ? ImageVariants::previewUrl($record->avatar, 160) : null)
                    ->circular()
                    ->imageHeight(36),
                TextColumn::make('name')
                    ->label(__('Yazar'))
                    ->state(fn (Author $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (Author $record): ?string => $record->translate('role', 'tr')),
                TextColumn::make('posts_count')->label(__('Yazı'))->numeric()->alignEnd(),
            ])
            ->filters([
                Filter::make('has_posts')->label(__('Yazısı Olanlar'))->toggle()->query(fn (Builder $query): Builder => $query->has('posts')), Trash::filter()])
            ->recordActions([
                Trash::restore(),
                Trash::forceDelete(),
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    ...Trash::bulkActions(),
                    DeleteGuard::bulk(DeleteBulkAction::make(), static::deletionBlocker(...)),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            PostsRelationManager::class,
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAuthors::route('/'),
            'create' => CreateAuthor::route('/create'),
            'view' => ViewAuthor::route('/{record}'),
            'edit' => EditAuthor::route('/{record}/edit'),
        ];
    }
}
