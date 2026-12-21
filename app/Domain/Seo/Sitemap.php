<?php

namespace App\Domain\Seo;

use App\Models\Page;
use App\Support\Localization\Locales;
use XMLWriter;

/**
 * sitemap.xml (docs/20-architecture/20-seo-geo.md): the index of the
 * sitemaps, one per language and group. A group is a kind of page (GROUPS:
 * pages, products, product categories, scents, blog posts, blog
 * categories, blog authors, contracts, policies: Page::AGREEMENTS and
 * Page::POLICIES); a language's files live under
 * its own address prefix, as its pages do: Turkish /sitemap-pages.xml,
 * English /en/sitemap-pages.xml. A file lists only the addresses of its own
 * language (PublicAddresses) with their lastmod and a
 * product's photos as image:image; no other language's address is in it.
 * sitemap.xml lists every file, /sitemap-tr.xml and /sitemap-en.xml each
 * language's own. A group with more than CHUNK addresses is
 * split (/sitemap-products-2.xml). A language that is off has no file and
 * is not in the index. Addresses are canonical (config('shop.url')).
 */
final class Sitemap
{
    public const NS = 'http://www.sitemaps.org/schemas/sitemap/0.9';

    public const NS_IMAGE = 'http://www.google.com/schemas/sitemap-image/1.1';

    public function __construct(private readonly PublicAddresses $addresses) {}

    /** The kinds of page, in the order the index lists them: group => its title. */
    public const GROUPS = [
        'pages' => 'Sayfalar',
        'products' => 'Ürünler',
        'product-categories' => 'Ürün Kategorileri',
        'scents' => 'Kokular',
        'scent-collections' => 'Koku Koleksiyonları',
        'notes' => 'Koku Notaları',
        'blog-posts' => 'Blog Yazıları',
        'blog-categories' => 'Blog Kategorileri',
        'blog-authors' => 'Blog Yazarları',
        'services' => 'Hizmetler',
        'corporate' => 'Kurumsal',
        'stockists' => 'Satış Noktaları',
        'help' => 'Yardım',
        'contracts' => 'Sözleşmeler',
        'policies' => 'Politikalar',
    ];

    /** The fixed pages that belong to a group of their own (by route name); the rest are in "pages". */
    private const FIXED = [
        'scents' => ['scent-families'],
        'scent-collections' => ['scents'],
        'notes' => ['scent-notes'],
        'blog-posts' => ['journal'],
        'services' => ['services', 'gift-wrapping', 'engraving', 'refill-program', 'corporate-gifts', 'wholesale', 'events', 'space-scenting', 'discovery-program', 'box-builder'],
        'corporate' => ['about', 'ingredients', 'sustainability', 'press', 'careers', 'recalls', 'status'],
        'stockists' => ['stockists'],
        'help' => ['help', 'faq', 'care-hub', 'contact', 'shipping-returns', 'installments', 'gift-card-balance'],
    ];

    /** Addresses in one file (the limit is 50,000; photos make a product entry heavy). */
    public const CHUNK = 5000;

    /** The group an entry belongs to, by its key (PublicAddresses). */
    public static function groupOf(string $key): string
    {
        return match (true) {
            str_starts_with($key, 'product:') => 'products',
            str_starts_with($key, 'category:') => 'product-categories',
            str_starts_with($key, 'scent:') => 'scent-collections',
            str_starts_with($key, 'scent-note:') => 'notes',
            str_starts_with($key, 'scent-family:') => 'scents',
            str_starts_with($key, 'blog-post:') => 'blog-posts',
            str_starts_with($key, 'blog-category:') => 'blog-categories',
            str_starts_with($key, 'author:') => 'blog-authors',
            str_starts_with($key, 'stockist:') => 'stockists',
            $key === 'agreements', in_array($key, Page::AGREEMENTS, true) => 'contracts',
            $key === 'policies', in_array($key, Page::POLICIES, true) => 'policies',
            default => array_key_first(array_filter(self::FIXED, fn (array $names): bool => in_array($key, $names, true))) ?? 'pages',
        };
    }

    /** The file's address: its language's prefix, the group and the page when it is not the first. */
    public static function path(string $locale, string $group, int $page = 1): string
    {
        return Locales::prefix($locale).'sitemap-'.$group.($page > 1 ? '-'.$page : '').'.xml';
    }

    /**
     * What a language's group holds: its entries, in order.
     *
     * @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    private function members(string $locale, string $group): array
    {
        return array_values(array_filter(
            $this->entries(),
            fn (array $entry): bool => isset($entry['urls'][$locale]) && self::groupOf($entry['key']) === $group,
        ));
    }

    /** How many files a language's group has (0 when it is empty). */
    public function pages(string $locale, string $group): int
    {
        return (int) ceil(count($this->members($locale, $group)) / self::CHUNK);
    }

    /** The index of the whole shop: every file of every language that is on. */
    public function index(): string
    {
        return SeoCache::remember('sitemap:index', $this->addresses->ttl(...), fn (): string => $this->indexOf(Locales::all()));
    }

    /** One language's own index: only its files (/sitemap-tr.xml, /sitemap-en.xml). */
    public function languageIndex(string $locale): string
    {
        return SeoCache::remember("sitemap:index:{$locale}", $this->addresses->ttl(...), fn (): string => $this->indexOf([$locale]));
    }

    /** @param  list<string>  $locales */
    private function indexOf(array $locales): string
    {
        $xml = $this->open();
        $xml->startElement('sitemapindex');
        $xml->writeAttribute('xmlns', self::NS);

        foreach ($locales as $locale) {
            foreach (array_keys(self::GROUPS) as $group) {
                foreach (array_chunk($this->members($locale, $group), self::CHUNK) as $index => $chunk) {
                    $xml->startElement('sitemap');
                    $xml->writeElement('loc', shop_url(self::path($locale, $group, $index + 1)));
                    $dates = array_filter(array_column($chunk, 'lastmod'));

                    if ($dates !== []) {
                        $xml->writeElement('lastmod', collect($dates)->sortBy(fn (string $date): int => (int) strtotime($date))->last());
                    }

                    $xml->endElement();
                }
            }
        }

        $xml->endElement();

        return $xml->outputMemory();
    }

    /** One file: a language's group, page $page (1 is the first); null when there is no such file. */
    public function show(string $locale, string $group, int $page = 1): ?string
    {
        if (! array_key_exists($group, self::GROUPS) || $page < 1 || $page > $this->pages($locale, $group)) {
            return null;
        }

        return SeoCache::remember("sitemap:{$locale}:{$group}:{$page}", $this->addresses->ttl(...), function () use ($locale, $group, $page): string {
            $xml = $this->open();
            $xml->startElement('urlset');
            $xml->writeAttribute('xmlns', self::NS);
            $xml->writeAttribute('xmlns:image', self::NS_IMAGE);

            foreach (array_slice($this->members($locale, $group), ($page - 1) * self::CHUNK, self::CHUNK) as $entry) {
                $xml->startElement('url');
                $xml->writeElement('loc', $entry['urls'][$locale]);

                if ($entry['lastmod'] !== null) {
                    $xml->writeElement('lastmod', $entry['lastmod']);
                }

                foreach ($entry['images'] as $image) {
                    $xml->startElement('image:image');
                    $xml->writeElement('image:loc', $image);
                    $xml->endElement();
                }

                $xml->endElement();
            }

            $xml->endElement();

            return $xml->outputMemory();
        });
    }

    /**
     * @return list<array{key: string, urls: array<string, string>, lastmod: string|null, images: list<string>}>
     */
    private function entries(): array
    {
        return $this->addresses->cached();
    }

    private function open(): XMLWriter
    {
        $xml = new XMLWriter;
        $xml->openMemory();
        $xml->setIndent(true);
        $xml->setIndentString('  ');
        $xml->startDocument('1.0', 'UTF-8');

        return $xml;
    }
}
