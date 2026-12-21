<?php

namespace App\Filament\Resources\Pages;

use App\Filament\Resources\CorporatePages\CorporatePageResource;
use App\Filament\Resources\Pages\Pages\CreatePage;
use App\Filament\Resources\Pages\Pages\EditPage;
use App\Filament\Resources\Pages\Pages\EditSitePage;
use App\Filament\Resources\Pages\Pages\ListPages;
use App\Filament\Resources\Pages\Pages\ViewPage;
use App\Filament\Resources\Pages\Schemas\PageForm;
use App\Filament\Resources\Pages\Schemas\PageInfolist;
use App\Filament\Resources\Pages\Tables\PagesTable;
use App\Filament\Resources\ServicePages\ServicePageResource;
use App\Filament\Resources\Shared\ActivityRelationManager;
use App\Filament\Resources\Shared\AuthorizesByRole;
use App\Filament\Resources\Shared\HasTrash;
use App\Filament\Resources\SinglePages\CareersPageResource;
use App\Filament\Resources\SinglePages\FaqPageResource;
use App\Filament\Resources\SinglePages\HelpPageResource;
use App\Filament\Resources\SinglePages\StockistsPageResource;
use App\Filament\Support\CatalogRoles;
use App\Filament\Support\ResolvesRecordsBySlug;
use App\Models\Page;
use BackedEnum;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Editable page texts (docs/40-blueprints/pages.md): the legal texts and
 * the pages whose words live in the database, keyed by their route name
 * and addressed by it (/admin/pages/privacy/edit). The legal texts are
 * listed under Ayarlar › Politikalar & Sözleşmeler (PolicyResource), the
 * service pages under İçerik › Hizmet Sayfaları (ServicePageResource) and
 * İçerik › Kurumsal Sayfalar (CorporatePageResource). A few service pages
 * are listed here (Page::GENERAL): they open with the service pages' form
 * (EditSitePage, /admin/pages/wholesale/texts) and are never deleted.
 */
class PageResource extends Resource
{
    use AuthorizesByRole, HasTrash, ResolvesRecordsBySlug {
        ResolvesRecordsBySlug::getUrl as private addressedUrl;
    }

    protected static ?string $model = Page::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('Sayfa');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Sayfalar');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('İçerik');
    }

    protected static function recordAddressColumns(): array
    {
        return ['key'];
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Page ? self::pageTitle($record) : static::getModelLabel();
    }

    /** The page's title; a service page's own when the panel wrote none. */
    public static function pageTitle(Page $page): string
    {
        return in_array($page->key, Page::GENERAL, true) ? ServicePageResource::title($page) : (string) $page->translate('title', 'tr');
    }

    /** A service page listed here opens in its own form, whichever page is asked for. */
    public static function getUrl(?string $name = null, array $parameters = [], bool $isAbsolute = true, ?string $panel = null, ?Model $tenant = null, bool $shouldGuessMissingParameters = false, ?string $configuration = null): string
    {
        $record = $parameters['record'] ?? null;

        if (static::class === self::class && in_array($name, ['view', 'edit'], true) && $record instanceof Page && in_array($record->key, Page::GENERAL, true)) {
            $name = 'texts';
        }

        return static::addressedUrl($name, $parameters, $isAbsolute, $panel, $tenant, $shouldGuessMissingParameters, $configuration);
    }

    /** Where a service page's texts are edited; null for any other page. */
    public static function serviceFormUrl(Page $page): ?string
    {
        $resource = match (true) {
            in_array($page->key, Page::GENERAL, true) => self::class,
            $page->key === 'careers' => CareersPageResource::class,
            $page->key === 'faq' => FaqPageResource::class,
            $page->key === 'help' => HelpPageResource::class,
            $page->key === 'stockists' => StockistsPageResource::class,
            in_array($page->key, Page::CORPORATE, true) => CorporatePageResource::class,
            in_array($page->key, Page::serviceKeys(), true) => ServicePageResource::class,
            default => null,
        };

        return $resource === null ? null : $resource::getUrl('edit', ['record' => $page]);
    }

    /** The page on the storefront: its route, when one has the key. */
    public static function storefrontUrl(Page $page): ?string
    {
        try {
            return Route::has($page->key) ? route($page->key) : null;
        } catch (Throwable) {
            return null;
        }
    }

    protected static function roleAbilities(): array
    {
        return CatalogRoles::editable();
    }

    public static function form(Schema $schema): Schema
    {
        return PageForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return PageInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return PagesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            ActivityRelationManager::class,
        ];
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return parent::getGlobalSearchEloquentQuery()->whereNotIn('key', Page::listedElsewhere());
    }

    /** @return Collection<int, GlobalSearchResult> the pages found by their address, and the service pages of this list by their title */
    public static function getGlobalSearchResults(string $search): Collection
    {
        $results = parent::getGlobalSearchResults($search);

        if (static::class !== self::class) {
            return $results;
        }

        $pages = Page::query()->whereIn('key', ServicePageResource::keysLike($search, Page::GENERAL))->get()
            ->map(fn (Page $page): GlobalSearchResult => new GlobalSearchResult(title: self::pageTitle($page), url: static::getUrl('edit', ['record' => $page])));

        return $results->concat($pages)->unique(fn (GlobalSearchResult $result): string => $result->url)->values();
    }

    /** @return array<int, string> */
    public static function getGloballySearchableAttributes(): array
    {
        return ['key'];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'view' => ViewPage::route('/{record}'),
            'edit' => EditPage::route('/{record}/edit'),
            'texts' => EditSitePage::route('/{record}/texts'),
        ];
    }
}
