<?php

namespace App\Filament\Resources\BlogPosts;

use App\Filament\Resources\BlogPosts\Pages\CreateBlogPost;
use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Filament\Resources\BlogPosts\Pages\ListBlogPosts;
use App\Filament\Resources\BlogPosts\Pages\ViewBlogPost;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostForm;
use App\Filament\Resources\BlogPosts\Schemas\BlogPostInfolist;
use App\Filament\Resources\BlogPosts\Tables\BlogPostsTable;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\Shared\SearchesBySlug;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\BlogPost;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;

/**
 * Blog posts (docs/40-blueprints/blog-posts.md): /blog/<slug>/, with a
 * topic, an author, tags, a cover and the products they talk about.
 */
class BlogPostResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug, SearchesBySlug;

    protected static ?string $model = BlogPost::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('Blog Yazısı');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Blog Yazıları');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('İçerik');
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof BlogPost ? (string) $record->translate('title', 'tr') : static::getModelLabel();
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return BlogPostForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return BlogPostInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BlogPostsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ActivityRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBlogPosts::route('/'),
            'create' => CreateBlogPost::route('/create'),
            'view' => ViewBlogPost::route('/{record}'),
            'edit' => EditBlogPost::route('/{record}/edit'),
        ];
    }
}
