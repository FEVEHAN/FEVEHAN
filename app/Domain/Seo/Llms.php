<?php

namespace App\Domain\Seo;

use App\Support\Localization\Locales;

/**
 * llms.txt and llms-full.txt (llmstxt.org; docs/20-architecture/20-seo-geo.md,
 * decision 0019), in the design system's format (tools/build.py ›
 * mirrors()):
 *
 * - llms.txt: the brand, a one-line summary, how the Markdown copies are
 *   reached, then every public page, Turkish and English, as
 *   "- [Title](address/index.md): description". Title and description are
 *   the page's own <title> (before " · ") and meta description
 *   (MirrorPages renders each page), so the list says what the pages say.
 * - llms-full.txt: every page's Markdown mirror, Turkish then English,
 *   separated by rules.
 *
 * The pages are those of the sitemaps (PublicAddresses); an address that
 * does not answer as a public page is left out.
 */
final class Llms
{
    public const SUMMARY = 'Oda kokusu, mum ve tütsü: kokulu mum, oda spreyi, çubuklu difüzör, tütsü ve hediye setleri. Türkiye’den gönderim';

    public const MIRRORS = 'Her sayfanın Markdown karşılığı aynı adresin sonuna index.md eklenerek yayınlanır. Fiyatlar KDV dâhil, Türk lirası.';

    /** The heading of a language's section: its own name (English, Deutsch). */
    public static function section(string $locale): string
    {
        return $locale === Locales::DEFAULT ? 'Türkçe' : Locales::name($locale);
    }

    /** The summary line: the languages that are on, in Turkish ("Türkçe ve İngilizce"). */
    public static function summary(): string
    {
        $names = array_map(fn (string $code): string => match ($code) {
            'tr' => 'Türkçe',
            'en' => 'İngilizce',
            default => Locales::name($code),
        }, Locales::all());
        $last = array_pop($names);
        $list = $names === [] ? $last : implode(', ', $names).' ve '.$last;

        return self::SUMMARY.'; '.$list.'.';
    }

    /** Rendering every page once takes a while (the first request after a change). */
    private const BUILD_SECONDS = 600;

    public function __construct(
        private readonly PublicAddresses $addresses,
        private readonly MirrorPages $pages,
    ) {}

    public function index(): string
    {
        return SeoCache::remember('llms', SeoCache::TTL, function (): string {
            $lines = ['# '.config('shop.brand'), '', '> '.self::summary(), '', self::MIRRORS, ''];

            foreach ($this->pages() as $locale => $pages) {
                $lines[] = '## '.self::section($locale);
                $lines[] = '';

                foreach ($pages as $page) {
                    $link = '['.$page['name'].']('.self::markdownUrl($page['canonical']).')';
                    $lines[] = $page['description'] !== '' ? "- {$link}: {$page['description']}" : "- {$link}";
                }

                $lines[] = '';
            }

            $lines = [...$lines, '## Ek', '', '- [Tüm içerik tek dosyada]('.shop_url('llms-full.txt').'): bu sayfaların Markdown metinleri art arda'];

            return implode("\n", $lines)."\n";
        });
    }

    public function full(): string
    {
        return SeoCache::remember('llms-full', SeoCache::TTL, function (): string {
            $texts = [];

            foreach ($this->pages() as $pages) {
                foreach ($pages as $page) {
                    $texts[] = trim($page['markdown']);
                }
            }

            return '# '.config('shop.brand').": tüm içerik\n\n".implode("\n\n---\n\n", $texts)."\n";
        });
    }

    /** The Markdown copy of a page: its address plus index.md (shell.py › md_url). */
    public static function markdownUrl(string $url): string
    {
        return str_ends_with($url, '/') ? $url.'index.md' : $url.'.md';
    }

    /**
     * The public pages that answer, by language.
     *
     * @return array<string, list<array{path: string, canonical: string, title: string, name: string, description: string, markdown: string}>>
     */
    private function pages(): array
    {
        if (! app()->runningInConsole()) {
            set_time_limit(self::BUILD_SECONDS);
        }

        $byLocale = array_fill_keys(Locales::all(), []);

        foreach ($this->addresses->cached() as $entry) {
            foreach ($entry['urls'] as $locale => $url) {
                $page = isset($byLocale[$locale]) ? $this->pages->find((string) parse_url($url, PHP_URL_PATH)) : null;

                if ($page !== null) {
                    $byLocale[$locale][] = $page;
                }
            }
        }

        return $byLocale;
    }
}
