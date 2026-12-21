<?php

namespace App\Http\Middleware;

use App\Domain\Seo\MirrorPages;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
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
 * Control: public", a canonical link); any other address is 404. A page
 * that moved for good (a changed slug, capitals) sends the mirror along
 * with 301. The response names the HTML page as canonical (Link header),
 * so search engines keep the page, not its copy.
 */
class MarkdownMirror
{
    use SendsGeneratedFile;

    public const SUFFIX = 'index.md';

    public function __construct(private readonly MirrorPages $pages) {}

    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if (! str_ends_with($path, '/'.self::SUFFIX) || ! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $next($request);
        }

        $pagePath = substr($path, 0, -strlen(self::SUFFIX));
        $found = $this->pages->lookup($pagePath);

        if ($found['page'] === null) {
            abort_if($found['redirect'] === null || $found['redirect'] === $pagePath, 404);

            return redirect()->to($request->getSchemeAndHttpHost().$request->getBaseUrl().$found['redirect'].self::SUFFIX, 301);
        }

        return $this->generatedFile($request, $found['page']['markdown'], 'text/markdown; charset=utf-8', [
            'Link' => '<'.$found['page']['canonical'].'>; rel="canonical"',
        ]);
    }
}
