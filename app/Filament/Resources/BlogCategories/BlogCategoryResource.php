<?php

namespace App\Filament\Resources\BlogCategories;

use App\Filament\Resources\BlogCategories\Pages\CreateBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\EditBlogCategory;
use App\Filament\Resources\BlogCategories\Pages\ListBlogCategories;
use App\Filament\Resources\BlogCategories\Pages\ViewBlogCategory;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ContentFields;
use App\Filament\Support\DeleteGuard;
use App\Filament\Support\Fields;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Filament\Support\StorefrontAction;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Blog categories (docs/40-blueprints/blog-categories.md): /blog/<slug>/, in
 * the same address space as the posts and the authors.
 */
class BlogCategoryResource extends Resource
{
    use AuthorizesByRole, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = BlogCategory::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('Blog Kategorisi');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog Kategorileri');
    }

    public static function getNavigationLabel(): string
    {
        return __('Kategoriler');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('İçerik');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof BlogCategory ? (string) $record->translate('name', 'tr') : static::getModelLabel();
    }

    public static function deletionBlocker(Model $category): ?string
    {
        return BlogPost::query()->where('blog_category_id', $category->getKey())->exists()
            ? __('Bu kategoride yazı var; önce yazıları başka bir kategoriye taşıyın.')
            : null;
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Blog Kategorisi'))
                ->columns(['default' => 1, 'md' => 2])
                ->columnSpanFull()
                ->schema([
                    Fields::nameAndSlug(BlogCategory::class, __('Konu Adı'), 60),
                    ContentFields::icon(),
                    TextInput::make('sort')->label(__('Sıralama'))->integer()->minValue(0)->maxValue(65535)->default(0),
                    Fields::translatableTextarea('description', __('Açıklama'), 300, 2),
                    Fields::translatable('lead', __('Giriş Cümlesi'), fn (string $path): Field => Textarea::make($path)
                        ->rows(2)
                        ->maxLength(300)
                        ->autosize()
                        ->helperText($path === 'lead.tr' ? __('Konu sayfasının başlığı altında görünür; boşsa açıklama kullanılır.') : null)),
                ]),
            Fields::seo()->columnSpanFull(),
        ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Blog Kategorisi'))
                ->columns(['default' => 1, 'md' => 3])
                ->columnSpanFull()
                ->schema([
                    TextEntry::make('name_tr')->label(__('Ad (Türkçe)'))->state(fn (BlogCategory $record): string => (string) $record->translate('name', 'tr')),
                    ...Fields::otherLanguageEntries('name', __('Ad')),
                    TextEntry::make('icon')->label(__('İkon'))->placeholder(__('Yok')),
                    TextEntry::make('description')->label(__('Açıklama'))->placeholder(__('Yok'))->columnSpanFull(),
                    TextEntry::make('posts')->label(__('Yazı'))->state(fn (BlogCategory $record): int => $record->posts()->count()),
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
                TextColumn::make('name')
                    ->label(__('Konu'))
                    ->state(fn (BlogCategory $record): string => (string) $record->translate('name', 'tr'))
                    ->description(fn (BlogCategory $record): string => '/blog/'.$record->translate('slug', 'tr').'/'),
                TextColumn::make('icon')->label(__('İkon'))->placeholder(__('Yok'))->toggleable(),
                TextColumn::make('posts_count')->label(__('Yazı'))->numeric()->alignEnd(),
            ])
            ->filters([
                Filter::make('has_posts')->label(__('Yazısı Olanlar'))->toggle()->query(fn (Builder $query): Builder => $query->has('posts')),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                StorefrontAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteGuard::bulk(DeleteBulkAction::make(), static::deletionBlocker(...)),
                ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogCategories::route('/'),
            'create' => CreateBlogCategory::route('/create'),
            'view' => ViewBlogCategory::route('/{record}'),
            'edit' => EditBlogCategory::route('/{record}/edit'),
        ];
    }
}
