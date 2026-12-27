<?php

namespace App\Domain\Seo;

use App\Support\Localization\Locales;
use Dom\HTMLDocument;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Public pages as llms.txt and the Markdown mirrors see them: each address
 * is rendered once (PageRenderer) and kept (SeoCache) as its title,
 * description, canonical address and Markdown text. The title and the
 * description are the page's own <title> and meta description, so llms.txt
 * says what the page says.
 *
 * Only a public page has a mirror: the response is 200 with PageCache's
 * "Cache-Control: public" and the page carries its canonical link (an
 * indexable page, decision 0058). Personal pages, flow steps, states
 * (noindex) and error pages have none; they are not cached, so an unknown
 * address never fills the cache. A permanent redirect (an upper-case
 * address, a missing slash) is reported, so the mirror can follow it; an
 * address written with another slug of the record (the other language's,
 * an old one) answers 200 and gets the mirror of the record's own page.
 */
final class MirrorPages
{
    /** A storefront path: lowercase words between slashes, always ending with a slash. */
    /** The HTML parser holds a page several times over in memory: a page past this size has no mirror (the biggest today is 110 KB). */
    public const MAX_HTML_BYTES = 2_000_000;

    public const PATH = '#^/(?:[a-z0-9]+(?:-[a-z0-9]+)*/)*$#';

    public function __construct(private readonly PageRenderer $renderer) {}

    /**
     * The page at a path, or null when it is not a public page.
     *
     * @return array{path: string, canonical: string, title: string, name: string, description: string, markdown: string}|null
     */
    public function find(string $path): ?array
    {
        return $this->lookup($path)['page'];
    }

    /**
     * The page at a path, or where the path moved for good (301/308 to
     * another storefront path).
     *
     * @return array{page: array{path: string, canonical: string, title: string, name: string, description: string, markdown: string}|null, redirect: string|null}
     */
    public function lookup(string $path): array
    {
        if (preg_match('#^/[A-Za-z0-9/-]*/$|^/$#', $path) !== 1 || str_contains($path, '//')) {
            return ['page' => null, 'redirect' => null];
        }

        $canonicalPath = preg_match(self::PATH, $path) === 1;

        if ($canonicalPath && is_array($page = SeoCache::get('page:'.$path))) {
            return ['page' => $page, 'redirect' => null];
        }

        $response = $this->renderer->render($path);
        $page = $canonicalPath ? $this->snapshot($path, $response) : null;

        if ($page !== null) {
            SeoCache::put('page:'.$path, $page);
        }

        /* An address written with another slug of the record (the other language's, an old one) shows the record's page: its mirror is that page's. */
        if ($page === null && ($own = $this->ownPath($path, $response)) !== null) {
            return ['page' => $this->snapshotOf($own), 'redirect' => null];
        }

        return ['page' => $page, 'redirect' => $page === null ? $this->permanentRedirect($response) : null];
    }

    /**
     * The path an indexable page names as canonical when it is not the path
     * asked for (SlugController, BlogController: one record, several
     * slugs); null for anything else. A state (a filtered list: "noindex")
     * has no mirror, and the page named must name itself.
     */
    private function ownPath(string $path, Response $response): ?string
    {
        $html = $response->getContent();

        if ($response->getStatusCode() !== 200
            || ! $response->headers->hasCacheControlDirective('public')
            || ! is_string($html)
            || strlen($html) > self::MAX_HTML_BYTES
            || preg_match('#<meta name="robots"#', $html) === 1
            || preg_match('#<link rel="canonical" href="([^"]+)"#', $html, $found) !== 1) {
            return null;
        }

        $own = (string) parse_url(html_entity_decode($found[1]), PHP_URL_PATH);

        return $own !== $path && preg_match(self::PATH, $own) === 1 && is_array($this->snapshotOf($own)) ? $own : null;
    }

    /** @return array{path: string, canonical: string, title: string, name: string, description: string, markdown: string}|null */
    private function snapshotOf(string $path): ?array
    {
        if (is_array($page = SeoCache::get('page:'.$path))) {
            return $page;
        }

        $page = $this->snapshot($path, $this->renderer->render($path));

        if ($page !== null) {
            SeoCache::put('page:'.$path, $page);
        }

        return $page;
    }

    /**
     * @return array{path: string, canonical: string, title: string, name: string, description: string, markdown: string}|null
     */
    private function snapshot(string $path, Response $response): ?array
    {
        $html = $response->getContent();

        if ($response->getStatusCode() !== 200
            || ! $response->headers->hasCacheControlDirective('public')
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || ! is_string($html)
            || strlen($html) > self::MAX_HTML_BYTES) {
            return null;
        }

        $document = MarkdownMirror::parse($html);
        $canonical = $this->attribute($document, 'link[rel="canonical"]', 'href');

        /* A page that names another address as canonical (a filtered list, a record shown in Turkish under another language's address) is a state of that page: it has no mirror of its own. */
        if ($canonical === '' || rtrim((string) parse_url($canonical, PHP_URL_PATH), '/') !== rtrim($path, '/')) {
            return null;
        }

        $title = trim((string) $document->querySelector('title')?->textContent);
        $description = $this->attribute($document, 'meta[name="description"]', 'content');
        $links = new MirrorLinks($canonical, [$this->renderer->root()]);
        $markdown = MarkdownMirror::markdown($document, $links, $canonical, $title, $description);

        /* The source line in the page's language ("Source: <…>", "Quelle: <…>", "Source : <…>"). */
        if (($locale = Locales::ofPath($path)) !== Locales::DEFAULT) {
            $label = Str::before((string) __('Kaynak: :page.', ['page' => '<'], $locale), '<');
            $markdown = Str::replaceFirst("\nKaynak: <", "\n{$label}<", $markdown);
        }

        return [
            'path' => $path,
            'canonical' => $canonical,
            'title' => $title,
            'name' => explode(' · ', $title)[0],
            'description' => $description,
            'markdown' => $markdown,
        ];
    }

    private function permanentRedirect(Response $response): ?string
    {
        if (! in_array($response->getStatusCode(), [301, 308], true)) {
            return null;
        }

        $target = (string) parse_url((string) $response->headers->get('Location'), PHP_URL_PATH);

        return preg_match(self::PATH, $target) === 1 ? $target : null;
    }

    private function attribute(HTMLDocument $document, string $selector, string $name): string
    {
        return trim((string) $document->querySelector($selector)?->getAttribute($name));
    }
}
