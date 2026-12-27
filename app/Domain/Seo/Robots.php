<?php

namespace App\Domain\Seo;

use App\Support\Localization\Locales;
use App\Support\RoutePlan;
use Illuminate\Routing\Route;
use Illuminate\Support\Str;

/**
 * robots.txt (decisions 0025, 0044): search and AI crawlers are welcome;
 * personal pages and flow steps are kept out in both languages; the
 * sitemap of each language that is on is named. The same text as design-system/robots.txt
 * (tools/build.py › mirrors(), routes.py › disallow()), read from the
 * registered routes.
 */
final class Robots
{
    public function text(): string
    {
        $lines = ['User-agent: *', 'Allow: /'];

        foreach ($this->disallow() as $path) {
            $lines[] = 'Disallow: '.$path;
        }

        /* Each language's own sitemap: /sitemap.xml, /en/sitemap.xml. */
        $sitemaps = array_map(fn (string $locale): string => 'Sitemap: '.shop_url(Sitemap::indexPath($locale)), Locales::all());

        return implode("\n", [...$lines, '', ...$sitemaps, '']);
    }

    /**
     * Personal pages and flow steps (GET routes marked ->kind('private')),
     * Turkish then English, in route order. A section whose index is public
     * keeps it: only the private page is listed (/bulten/onay/ under the
     * public /bulten/); otherwise the section is (/hesabim/). The offline
     * page is listed too (routes.py; the service worker precaches it, the
     * crawlers need not).
     *
     * @return list<string>
     */
    public function disallow(): array
    {
        $public = RoutePlan::publicPaths()->all();
        $byName = [];

        foreach (RoutePlan::ofKind('private') as $route) {
            /** @var Route $route */
            $name = (string) $route->getName();
            $byName[Locales::plainRouteName($name)][Locales::ofRouteName($name)] = $route->uri();
        }

        $paths = [];

        foreach ($byName as $uris) {
            foreach (Locales::all() as $locale) {
                if (! isset($uris[$locale])) {
                    continue;
                }

                $parts = array_values(array_filter(explode('/', Str::before($uris[$locale], '{')), fn (string $part): bool => $part !== ''));
                $depth = Locales::ofPath(implode('/', $parts)) === Locales::DEFAULT ? 1 : 2;

                if (count($parts) < $depth) {
                    continue;   // never the whole site (/ or /en/)
                }

                $head = RoutePlan::path(implode('/', array_slice($parts, 0, $depth)));
                $paths[] = in_array($head, $public, true) ? RoutePlan::path(implode('/', $parts)) : $head;
            }
        }

        return array_values(array_unique($paths));
    }
}
