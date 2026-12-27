<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\Sitemap;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A language's sitemap, under its own prefix: its index (/sitemap.xml,
 * /en/sitemap.xml) and the file of each group (/sitemap-pages.xml,
 * /en/sitemap-products.xml, /sitemap-blog-posts-2.xml). The language comes
 * from the address prefix: the route's default (App\Domain\Seo\Sitemap).
 */
class SitemapController
{
    use SendsGeneratedFile;

    public function index(Request $request, Sitemap $sitemap, string $locale): Response
    {
        abort_unless(Locales::isActive($locale), 404);

        /* These routes sit outside the locale middleware: the not-found page is drawn in the address's language. */
        app()->setLocale($locale);

        return $this->generatedFile($request, $sitemap->index($locale), 'application/xml; charset=utf-8');
    }

    /** $name is "products" or "products-2" (the language, the route's default, comes after the name). */
    public function show(Request $request, Sitemap $sitemap, string $name, string $locale): Response
    {
        abort_unless(Locales::isActive($locale), 404);

        app()->setLocale($locale);

        [$group, $page] = preg_match('/^([a-z]+(?:-[a-z]+)*)-(\d+)$/', $name, $match) === 1 ? [$match[1], (int) $match[2]] : [$name, 1];
        $xml = $page === 1 && $name !== $group ? null : $sitemap->show($locale, $group, $page);

        abort_if($xml === null, 404);

        return $this->generatedFile($request, $xml, 'application/xml; charset=utf-8');
    }
}
