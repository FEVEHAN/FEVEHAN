<?php

namespace App\Http\Middleware;

use App\Domain\Seo\MirrorPages;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use App\Support\Localization\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Markdown mirror of every public page (docs/20-architecture/40-urls-
 * and-i18n.md › Markdown aynaları): the page's address plus index.md
 * (/amber-ve-sedir/index.md, /en/about/index.md, /index.md for the home
 * page) answers text/markdown, the page's main content as
 * design-system/src/mirror.py writes it (App\Domain\Seo\MarkdownMirror).
 *
 * Global middleware, ahead of routing: no route has these addresses. The
 * page is rendered as an anonymous visitor sees it (App\Domain\Seo\
 * PageRenderer) and has a mirror only when it is public (200, "Cache-
 * Control: public", a canonical link); any other address is 404. An address
 * typed with capitals sends the mirror along with 301 (as the page itself
 * is); an address written with another slug of the record (the other
 * language's, an old one) answers 200 with the mirror of the record's own
 * page, as the page does. The response names the HTML page as canonical (Link header),
 * so search engines keep the page, not its copy.
 *
 * An agent may also ask the page's own address for Markdown ("Accept:
 * text/markdown"): it gets the same text. Only that answer varies by Accept
 * and is kept out of shared caches; the HTML page carries no "Vary: Accept",
 * because the service worker's cache would then miss its own pages.
 */
class MarkdownMirror
{
    use SendsGeneratedFile;

    public const SUFFIX = 'index.md';

    public function __construct(private readonly MirrorPages $pages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if ($this->asksForMarkdown($request) && ($page = $this->pages->find($path)) !== null) {
            $response = $this->generatedFile($request, $page['markdown'], 'text/markdown; charset=utf-8', $this->headers($page['canonical']));
            $response->headers->set('Cache-Control', 'private, max-age=0');
            $response->setVary('Accept', false);

            return $response;
        }

        if (! str_ends_with($path, '/'.self::SUFFIX) || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $pagePath = substr($path, 0, -strlen(self::SUFFIX));
        $found = $this->pages->lookup($pagePath);

        if ($found['page'] === null) {
            abort_if($found['redirect'] === null || $found['redirect'] === $pagePath, 404);

            return redirect()->to($request->getSchemeAndHttpHost().$request->getBaseUrl().$found['redirect'].self::SUFFIX, 301);
        }

        return $this->generatedFile($request, $found['page']['markdown'], 'text/markdown; charset=utf-8', $this->headers($found['page']['canonical']));
    }

    /** A page address without a query, asked with "Accept: text/markdown" ahead of HTML (a browser never sends it). */
    private function asksForMarkdown(Request $request): bool
    {
        return in_array($request->getMethod(), ['GET', 'HEAD'], true)
            && str_contains((string) $request->headers->get('Accept'), 'text/markdown')
            && $request->getQueryString() === null
            && preg_match(MirrorPages::PATH, $request->getPathInfo()) === 1
            && $request->prefers(['text/html', 'text/markdown']) === 'text/markdown';
    }

    /** @return array<string, string> */
    private function headers(string $canonical): array
    {
        return [
            'Link' => '<'.$canonical.'>; rel="canonical"',
            'Content-Language' => Locales::ofPath((string) parse_url($canonical, PHP_URL_PATH)),
        ];
    }
}
