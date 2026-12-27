<?php

namespace App\Support;

use App\Support\Localization\Locales;
use Illuminate\Routing\Route;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route as Router;
use Illuminate\Support\Str;

/**
 * Reads the URL plan from the registered routes (decision 0058): which
 * storefront addresses are public (indexed, in the sitemap and llms.txt)
 * and which are private (robots.txt Disallow, never stored by the service
 * worker). The Laravel counterpart of design-system/src/routes.py.
 */
final class RoutePlan
{
    /** @return Collection<int, Route> */
    public static function storefront(): Collection
    {
        return collect(Router::getRoutes()->getRoutes())
            ->filter(fn (Route $route): bool => $route->getAction('storefront') === true)
            ->filter(fn (Route $route): bool => in_array('GET', $route->methods(), true))
            ->filter(fn (Route $route): bool => Locales::isActive(Locales::ofPath($route->uri())));
    }

    /** @return Collection<int, Route> */
    public static function ofKind(string $kind): Collection
    {
        return self::storefront()->filter(fn (Route $route): bool => $route->getAction('kind') === $kind);
    }

    /**
     * Public addresses without parameters (fixed pages), both languages.
     *
     * @return Collection<int, string>
     */
    public static function publicPaths(): Collection
    {
        return self::ofKind('public')
            ->reject(fn (Route $route): bool => str_contains($route->uri(), '{'))
            ->map(fn (Route $route): string => self::path($route->uri()))
            ->unique()
            ->values();
    }

    /**
     * Personal paths, as robots.txt lists them: the section of a private
     * page (/hesabim/), or the page itself when its section is public
     * (/bulten/onay/ under the public /bulten/). The offline page is
     * private but precached on purpose, so it is left out.
     *
     * @return Collection<int, string>
     */
    public static function privatePaths(): Collection
    {
        $public = self::publicPaths()->all();

        return self::ofKind('private')
            ->reject(fn (Route $route): bool => in_array(Locales::plainRouteName((string) $route->getName()), ['offline'], true))
            ->map(function (Route $route) use ($public): string {
                $parts = array_values(array_filter(explode('/', Str::before($route->uri(), '{'))));
                $depth = Locales::ofPath(implode('/', $parts)) === Locales::DEFAULT ? 1 : 2;
                $head = '/'.implode('/', array_slice($parts, 0, $depth)).'/';

                return in_array($head, $public, true) ? self::path(implode('/', $parts)) : $head;
            })
            ->unique()
            ->sortBy(fn (string $path): int => -strlen($path))
            ->values();
    }

    /**
     * The name a route was given, without its language prefix; '' for a
     * route without one. The route cache names such a route itself
     * ("generated::…"), which is no name of ours: it stays another address
     * of a page listed under its own.
     */
    public static function nameOf(Route $route): string
    {
        $name = (string) $route->getName();

        return str_starts_with($name, 'generated::') ? '' : Locales::plainRouteName($name);
    }

    /** "hesabim/siparisler" → "/hesabim/siparisler/". */
    public static function path(string $uri): string
    {
        $uri = trim($uri, '/');

        return $uri === '' ? '/' : '/'.$uri.'/';
    }

    /**
     * The service worker's NETWORK_ONLY pattern (JavaScript regex literal).
     */
    public static function networkOnlyPattern(): string
    {
        $alternatives = self::privatePaths()
            ->map(fn (string $path): string => preg_quote(trim($path, '/'), '/'))
            ->implode('|');

        return '/^\/('.$alternatives.')(\/|$)/';
    }
}
