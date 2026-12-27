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
 *   "- [Title](address/index.md): description"; the English section opens
 *   with the same summary in English. Title and description are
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

    /**
     * The same introduction in a language other than Turkish, written above
     * that language's page list, and the closing link's two texts.
     *
     * @var array<string, array{summary: string, mirrors: string, full: string, full_note: string, full_title: string}>
     */
    public const INTRODUCTIONS = [
        'en' => [
            'summary' => 'Home fragrance, candles and incense: scented candles, room sprays, reed diffusers, incense and gift sets. Shipped from Türkiye.',
            'mirrors' => 'A Markdown copy of every page is published at the same address with index.md added. Prices include VAT and are in Turkish lira.',
            'full' => 'All content in one file',
            'full_note' => 'the Markdown text of these pages, one after another',
            'full_title' => 'all content',
        ],
        'de' => [
            'summary' => 'Raumduft, Kerzen und Räucherstäbchen: Duftkerzen, Raumsprays, Raumdüfte mit Stäbchen, Räucherwerk und Geschenksets. Versand aus der Türkei.',
            'mirrors' => 'Jede Seite gibt es auch als Markdown: dieselbe Adresse mit index.md am Ende. Die Preise verstehen sich inklusive MwSt. in türkischer Lira.',
            'full' => 'Alle Inhalte in einer Datei',
            'full_note' => 'der Markdown-Text dieser Seiten, einer nach dem anderen',
            'full_title' => 'alle Inhalte',
        ],
        'nl' => [
            'summary' => 'Huisparfum, kaarsen en wierook: geurkaarsen, roomsprays, geurstokjes, wierook en cadeausets. Verzonden vanuit Turkije.',
            'mirrors' => 'Van elke pagina staat een Markdown-versie op hetzelfde adres met index.md erachter. Prijzen zijn inclusief btw en in Turkse lira.',
            'full' => 'Alle inhoud in één bestand',
            'full_note' => 'de Markdown-tekst van deze pagina’s, achter elkaar',
            'full_title' => 'alle inhoud',
        ],
        'fr' => [
            'summary' => 'Parfums d’intérieur, bougies et encens : bougies parfumées, sprays d’intérieur, diffuseurs à bâtonnets, encens et coffrets cadeaux. Expédiés depuis la Turquie.',
            'mirrors' => 'Chaque page existe aussi en Markdown, à la même adresse suivie de index.md. Les prix s’entendent TVA comprise, en livres turques.',
            'full' => 'Tout le contenu en un seul fichier',
            'full_note' => 'le texte Markdown de ces pages, l’un après l’autre',
            'full_title' => 'tout le contenu',
        ],
    ];

    /** The heading of a language's section: its own name (English, Deutsch). */
    public static function section(string $locale): string
    {
        return $locale === Locales::DEFAULT ? 'Türkçe' : Locales::name($locale);
    }

    /** The summary line: the languages that are on, in Turkish ("Türkçe ve İngilizce"). */
    public static function summary(): string
    {
        $names = array_map(Locales::turkishName(...), Locales::all());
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

                if (isset(self::INTRODUCTIONS[$locale])) {
                    $lines[] = self::INTRODUCTIONS[$locale]['summary'].' '.self::INTRODUCTIONS[$locale]['mirrors'];
                    $lines[] = '';
                }

                foreach ($pages as $page) {
                    $link = '['.$page['name'].']('.self::markdownUrl($page['canonical']).')';
                    $lines[] = $page['description'] !== '' ? "- {$link}: {$page['description']}" : "- {$link}";
                }

                $lines[] = '';
            }

            $lines = [...$lines, '## Ek', '', '- [Tüm içerik tek dosyada]('.shop_url('llms-full.txt').'): bu sayfaların Markdown metinleri art arda'];

            foreach (array_intersect_key(self::INTRODUCTIONS, array_flip(Locales::all())) as $words) {
                $lines[] = '- ['.$words['full'].']('.shop_url('llms-full.txt').'): '.$words['full_note'];
            }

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

            $title = implode(' · ', ['tüm içerik', ...array_column(array_intersect_key(self::INTRODUCTIONS, array_flip(Locales::all())), 'full_title')]);

            return '# '.config('shop.brand').": {$title}\n\n".implode("\n\n---\n\n", $texts)."\n";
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
