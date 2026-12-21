<?php

namespace App\Filament\Resources\ServicePages;

use App\Domain\Content\ServicePages\ServicePageTexts;
use App\Filament\Resources\Pages\PageResource;
use App\Filament\Resources\ServicePages\Pages\EditServicePage;
use App\Filament\Resources\ServicePages\Pages\ListServicePages;
use App\Filament\Resources\ServicePages\Schemas\ServicePageForm;
use App\Filament\Resources\ServicePages\Tables\ServicePagesTable;
use App\Filament\Support\CatalogRoles;
use App\Models\Page;
use BackedEnum;
use Closure;
use Filament\GlobalSearch\GlobalSearchResult;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * İçerik › Hizmet Sayfaları (/admin/service-pages): the words and the lists
 * of the service pages (ServicePageTexts), with the settings behind them
 * (packages, stockists, notices …) on the same page. The set of pages is
 * fixed: a page's record holds only what the panel changed, and is made
 * the first time the list or the page is opened. The pages about the
 * company are listed on their own (CorporatePageResource), a few others
 * among the pages (PageResource, Page::GENERAL).
 */
class ServicePageResource extends PageResource
{
    protected static ?string $slug = 'service-pages';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 5;

    /** @return list<string> the pages of this list, in its order */
    public static function keys(): array
    {
        return array_values(array_diff(Page::serviceKeys(), Page::CORPORATE, Page::GENERAL, Page::SINGLE));
    }

    public static function getModelLabel(): string
    {
        return __('Hizmet Sayfası');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Hizmet Sayfaları');
    }

    /** Neither made nor deleted: the pages are the storefront's own. */
    protected static function roleAbilities(): array
    {
        return array_intersect_key(CatalogRoles::editable(), array_flip(['viewAny', 'view', 'update']));
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->whereIn('key', static::keys());
    }

    public static function resolveRecordRouteBinding(int|string $key, ?Closure $modifyQuery = null): ?Model
    {
        self::ensure();

        return parent::resolveRecordRouteBinding($key, $modifyQuery);
    }

    /**
     * Records for the pages that have none yet. They change nothing on the
     * storefront, so they carry no date (the sitemap's lastmod) and write
     * nothing to the activity log.
     */
    public static function ensure(): void
    {
        $missing = array_diff(Page::serviceKeys(), Page::query()->withTrashed()->whereIn('key', Page::serviceKeys())->pluck('key')->all());

        Page::withoutEvents(fn () => Page::withoutTimestamps(function () use ($missing): void {
            foreach ($missing as $key) {
                Page::query()->create(['key' => $key, 'title' => []]);
            }
        }));
    }

    /** The panel's title, else the page's own; without its :tokens (“Erken Erişim: :name”). */
    public static function title(Page $page): string
    {
        $title = (string) ($page->translate('title', 'tr') ?: __(ServicePageTexts::of($page->key)['title'] ?? $page->key));

        return trim((string) preg_replace('/:?\s*:[a-z_]+/', '', $title));
    }

    /**
     * @param  list<string>|null  $keys  the pages to look in; null: this list's
     * @return list<string> the keys of the pages whose title holds the words
     */
    public static function keysLike(string $search, ?array $keys = null): array
    {
        $search = Str::slug($search);

        return Page::query()->whereIn('key', $keys ?? static::keys())->get()
            ->filter(fn (Page $page): bool => str_contains(Str::slug(self::title($page).' '.$page->key), $search))
            ->pluck('key')->all();
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record instanceof Page ? self::title($record) : static::getModelLabel();
    }

    /** @return Collection<int, GlobalSearchResult> */
    public static function getGlobalSearchResults(string $search): Collection
    {
        self::ensure();

        return static::getEloquentQuery()->whereIn('key', static::keysLike($search))->get()
            ->map(fn (Page $page): GlobalSearchResult => new GlobalSearchResult(title: self::title($page), url: static::getUrl('edit', ['record' => $page])));
    }

    public static function form(Schema $schema): Schema
    {
        return ServicePageForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ServicePagesTable::configure($table, static::class);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListServicePages::route('/'),
            'edit' => EditServicePage::route('/{record}/edit'),
        ];
    }
}
