<?php

namespace App\Domain\Seo;

use App\Domain\Content\Pages\StockistsPage;
use App\Enums\ProductStatus;
use App\Models\Author;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Campaign;
use App\Models\Category;
use App\Models\Page;
use App\Models\Product;
use App\Models\ProductImage;
use App\Models\Scent;
use App\Models\ScentFamily;
use App\Models\ScentNote;
use App\Support\Localization\Locales;
use App\Support\RoutePlan;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Every public (indexable) address of the shop, in both languages: the
 * sitemaps, the HTML site map (SitemapPage) and llms.txt list the same pages (decision 0058, routes.py ›
 * kind "public").
 *
 * - Fixed pages: the GET routes marked ->kind('public') without parameters
 *   (RoutePlan), Turkish and English paired by route name. A route without
 *   a name is another address of a page listed under its own, so it is in
 *   no list; cached routes do not change that (RoutePlan::nameOf).
 * - Records: published products (with their photos), active categories
 *   that have a product on sale (a subcategory after its parent; an empty
 *   one is "noindex", Category::isIndexable) and scent pages, published scent
 *   notes, published blog posts and the topics, tags and authors that have
 *   one.
 * - Campaigns: none one by one. A running campaign has no page of its own
 *   (CampaignController::show answers 302 to where its card leads) and an
 *   ended one is left out of the sitemap; /kampanyalar/ lists them all.
 * - Personal pages, flow steps, states (filters, quick view) and responses
 *   are never here.
 *
 * Order (llms.txt reads it): the home page, categories, products, scent
 * pages, then the fixed pages in route order, the notes after the notes
 * index and the blog after the blog index.
 *
 * An entry: ['key' => route name or "product:12", 'urls' => [locale =>
 * canonical address], 'lastmod' => W3C date or null (the record's
 * updated_at; a fixed page's editable text or newest item), 'images' =>
 * [absolute image addresses]].
 */
class PublicAddresses
{
    /**
     * all(), kept until a record changes (SeoCache).
     *
     * @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    public function cached(): array
    {
        return SeoCache::remember('addresses', $this->ttl(...), fn (): array => $this->all());
    }

    /** How long a list stays right: until the next product or post with a later publish time opens, at most SeoCache::TTL. */
    public function ttl(): int
    {
        $next = collect([
            Product::query()->where('status', ProductStatus::Active)->where('published_at', '>', now())->min('published_at'),
            BlogPost::query()->where('published_at', '>', now())->min('published_at'),
        ])->filter()->min();

        return $next === null ? SeoCache::TTL : max(1, min(SeoCache::TTL, (int) ceil(now()->diffInSeconds(Carbon::parse($next)))));
    }

    /**
     * @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    public function all(): array
    {
        $fixed = $this->fixedPages();
        $entries = [];

        if (isset($fixed['home'])) {
            $entries[] = $fixed['home'];
        }

        array_push($entries, ...$this->categories(), ...$this->products(), ...$this->scents());

        $sections = ['scent-families' => fn (): array => $this->families(), 'scent-notes' => fn (): array => $this->notes(), 'journal' => fn (): array => $this->blog(), 'stockists' => fn (): array => $this->stockists()];

        foreach ($fixed as $name => $entry) {
            if ($name === 'home') {
                continue;
            }

            $entries[] = $entry;

            if (isset($sections[$name])) {
                array_push($entries, ...$sections[$name]());
                unset($sections[$name]);
            }
        }

        foreach ($sections as $records) {
            array_push($entries, ...$records());
        }

        return $entries;
    }

    /**
     * Public GET routes without parameters, by route name (Turkish order).
     *
     * @return array<string, array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    private function fixedPages(): array
    {
        $paths = [];

        foreach (RoutePlan::ofKind('public') as $route) {
            /** @var Route $route */
            $routeName = (string) $route->getName();
            $name = RoutePlan::nameOf($route);

            if (str_contains($route->uri(), '{') || $name === '') {
                continue;
            }

            $paths[$name][Locales::ofRouteName($routeName)] = RoutePlan::path($route->uri());
        }

        $pages = Page::query()->published()->get(['key', 'updated_at'])->keyBy('key');
        $newest = [
            'journal' => BlogPost::query()->published()->max('updated_at'),
            'scents' => Scent::query()->listed()->max('updated_at'),
            'scent-notes' => ScentNote::query()->published()->max('updated_at'),
            'scent-families' => ScentFamily::query()->max('updated_at'),
            'campaigns' => Campaign::query()->where('is_active', true)->max('updated_at'),
        ];

        $entries = [];

        foreach ($paths as $name => $byLocale) {
            if (! isset($byLocale[Locales::DEFAULT])) {
                continue;
            }

            /* The blog index is noindex until its first post. */
            if ($name === 'journal' && $newest['journal'] === null) {
                continue;
            }

            /* A legal text that is unpublished or deleted answers 404 (LegalController). */
            if (in_array($name, Page::legalKeys(), true) && ! in_array($name, Page::openLegalKeys(), true)) {
                continue;
            }

            $urls = [];

            foreach (Locales::all() as $locale) {
                if (isset($byLocale[$locale])) {
                    $urls[$locale] = shop_url($byLocale[$locale]);
                }
            }

            $lastmod = $pages->get($name)?->updated_at ?? $newest[$name] ?? null;

            $entries[$name] = $this->entry($name, $urls, $lastmod);
        }

        return $entries;
    }

    /** @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function categories(): array
    {
        $categories = Category::query()->active()->with('parent')->orderBy('sort')->orderBy('id')->get();
        $onSale = Product::query()->visible()->toBase()->selectRaw('category_id, count(*) as products')->groupBy('category_id')->pluck('products', 'category_id');
        $children = Category::query()->whereNotNull('parent_id')->pluck('parent_id', 'id');
        $entries = [];

        /* The count Category::products_count would ask for one by one: its own products and its subcategories'. */
        foreach ($categories as $category) {
            $ids = [$category->id, ...$children->filter(fn (int $parent): bool => $parent === $category->id)->keys()->all()];
            $category->setAttribute('products_count', (int) $onSale->only($ids)->sum());
        }

        /* An empty category is "noindex" (Category::isIndexable): it is in no list until a product is on sale in it. */
        $indexable = $categories->filter(fn (Category $category): bool => $category->isIndexable());

        foreach ($indexable->whereNull('parent_id') as $root) {
            $entries[] = $this->recordEntry('collection', $root);

            foreach ($indexable->where('parent_id', $root->id) as $child) {
                $entries[] = $this->recordEntry('collection', $child);
            }
        }

        return $entries;
    }

    /** @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function products(): array
    {
        return Product::query()
            ->published()
            ->with('images')
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->map(fn (Product $product): array => $this->recordEntry('product', $product, $product->images
                ->map(fn (ProductImage $image): string => $image->publicUrl())
                ->values()
                ->all()))
            ->all();
    }

    /** @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function scents(): array
    {
        return Scent::query()->listed()->orderBy('id')->get()
            ->map(fn (Scent $scent): array => $this->recordEntry('scent', $scent))
            ->all();
    }

    /** @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function families(): array
    {
        return ScentFamily::query()->orderBy('sort')->orderBy('id')->get()
            ->map(fn (ScentFamily $family): array => $this->recordEntry('scent-family', $family))
            ->all();
    }

    /** @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function notes(): array
    {
        /* Every published note is listed, with a long page of its own or not. */
        return ScentNote::query()->published()->orderBy('sort')->orderBy('id')->get()
            ->map(function (ScentNote $note): array {
                $urls = [];

                foreach (Locales::all() as $locale) {
                    if (! self::hasText($note, $locale)) {
                        continue;
                    }

                    Locales::in($locale, function () use ($note, $locale, &$urls): void {
                        $urls[$locale] = shop_url((string) parse_url(route('scent-note', $note), PHP_URL_PATH));
                    });
                }

                return $this->entry('scent-note:'.$note->getKey(), $urls, $note->updated_at);
            })
            ->values()
            ->all();
    }

    /** Each shop's own page. @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}> */
    private function stockists(): array
    {
        return array_map(function (array $shop): array {
            $urls = [];

            foreach (Locales::all() as $locale) {
                $urls[$locale] = Locales::in($locale, fn (): string => shop_url((string) parse_url(StockistsPage::url($shop['key']), PHP_URL_PATH)));
            }

            return $this->entry('stockist:'.$shop['key'], $urls, null);
        }, StockistsPage::shops());
    }

    /**
     * Topics, authors and tags with a published post, then the posts (newest first).
     *
     * @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    private function blog(): array
    {
        $published = fn (Builder $posts) => $posts->published();

        return [
            ...BlogCategory::query()->whereHas('posts', $published)->orderBy('sort')->orderBy('id')->get()
                ->map(fn (BlogCategory $topic): array => $this->recordEntry('blog', $topic)),
            ...Author::query()->whereHas('posts', $published)->orderBy('sort')->orderBy('id')->get()
                ->map(fn (Author $author): array => $this->recordEntry('blog', $author)),
            ...BlogPost::query()->latestPublished()->get()
                ->map(fn (BlogPost $post): array => $this->recordEntry('blog', $post)),
        ];
    }

    /**
     * @param  list<string>  $images
     * @return array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}
     */
    private function recordEntry(string $route, Model $record, array $images = []): array
    {
        $urls = [];

        foreach (Locales::all() as $locale) {
            if (self::hasText($record, $locale)) {
                $urls[$locale] = Locales::in($locale, fn (): string => shop_url((string) parse_url(route($route, $record), PHP_URL_PATH)));
            }
        }

        return $this->entry(Str::kebab(class_basename($record)).':'.$record->getKey(), $urls, $record->updated_at, $images);
    }

    /**
     * @param  array<string, string>  $urls
     * @param  list<string>  $images
     * @return array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}
     */
    private function entry(string $key, array $urls, DateTimeInterface|string|null $lastmod, array $images = []): array
    {
        if (is_string($lastmod)) {
            $lastmod = Carbon::parse($lastmod);
        }

        return [
            'key' => $key,
            'urls' => $urls,
            'lastmod' => $lastmod?->format(DateTimeInterface::ATOM),
            'images' => $images,
        ];
    }

    /**
     * Whether a record has its own text in a language: its name (or title)
     * is written there. A language lists only what it has itself; a record
     * left untranslated shows in Turkish only and is not in that language's
     * files.
     */
    public static function hasText(Model $record, string $locale): bool
    {
        if ($locale === Locales::DEFAULT || ! method_exists($record, 'getTranslatableAttributes')) {
            return true;
        }

        foreach (['name', 'title'] as $attribute) {
            if (in_array($attribute, $record->getTranslatableAttributes(), true)) {
                return filled($record->getTranslations($attribute)[$locale] ?? null);
            }
        }

        return true;
    }

    /**
     * Whether the page being answered is written in a language: every record
     * it is about (the route's models and the root record noted by
     * Locales::alternatesFor) has its text there. The head reads it: a page
     * shown in Turkish under another language's address names the Turkish
     * page as canonical and is no hreflang alternate, as it is in no sitemap
     * of that language.
     */
    public static function pageHasText(string $locale): bool
    {
        if ($locale === Locales::DEFAULT) {
            return true;
        }

        $records = [...array_values(request()->route()?->parameters() ?? []), request()->attributes->get('page_record')];

        foreach ($records as $record) {
            if ($record instanceof Model && ! self::hasText($record, $locale)) {
                return false;
            }
        }

        return true;
    }

    /** An image path (assets/media/x.png) or address as the public address. */
    public static function absolute(string $path): string
    {
        return preg_match('#^https?://#', $path) === 1 ? $path : shop_url($path);
    }
}
