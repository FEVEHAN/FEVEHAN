<?php

namespace App\Http\Controllers\Seo;

use App\Domain\Seo\Sitemap;
use App\Http\Controllers\Seo\Concerns\SendsGeneratedFile;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * sitemap.xml (the index) and the files of each language and group:
 * /sitemap-pages.xml, /en/sitemap-products.xml, /sitemap-blog-posts-2.xml
 * (App\Domain\Seo\Sitemap).
 */
class SitemapController
{
    use SendsGeneratedFile;

    public function index(Request $request, Sitemap $sitemap): Response
    {
        return $this->generatedFile($request, $sitemap->index(), 'application/xml; charset=utf-8');
    }

    /** $name is "products" or "products-2"; the language comes from the address prefix (the route's default, after the name). */
    public function show(Request $request, Sitemap $sitemap, string $name, string $locale): Response
    {
        abort_unless(Locales::isActive($locale), 404);

        [$group, $page] = preg_match('/^([a-z]+(?:-[a-z]+)*)-(\d+)$/', $name, $match) === 1 ? [$match[1], (int) $match[2]] : [$name, 1];
        $xml = $page === 1 && $name !== $group ? null : $sitemap->show($locale, $group, $page);

        abort_if($xml === null, 404);

        return $this->generatedFile($request, $xml, 'application/xml; charset=utf-8');
    }

    /** A language's own index (sitemap-tr.xml, sitemap-en.xml). */
    public function language(Request $request, Sitemap $sitemap, string $locale): Response
    {
        abort_unless(Locales::isActive($locale), 404);

        return $this->generatedFile($request, $sitemap->languageIndex($locale), 'application/xml; charset=utf-8');
    }
}
