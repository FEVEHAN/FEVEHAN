<?php

namespace App\Support\Localization;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Str;

/**
 * The URL plan in code (decision 0058, docs/20-architecture/40-urls-and-i18n.md):
 *
 * - One route name in both languages: route('contact') is /iletisim/ on a
 *   Turkish page and /en/contact/ on an English one (the English routes are
 *   registered as "en.contact").
 * - Root namespace: route('product', $product), route('collection',
 *   $category) and route('scent', $scent) build /<slug>/ from the model's
 *   slug in the page's language (one {slug} route resolves them).
 * - Every storefront address ends with a slash.
 */
class LocalizedUrlGenerator extends UrlGenerator
{
    /** Route names whose address is the model's root path (/amber-ve-sedir/). */
    public const ROOT_ROUTES = ['product', 'collection', 'scent', 'scent-note', 'scent-family'];

    /** Paths that never get a trailing slash: the admin panel, Livewire, files. */
    private const NO_SLASH = ['admin', 'livewire', 'filament', 'storage', 'build', 'up', 'horizon', '_boost'];

    public function route($name, $parameters = [], $absolute = true)
    {
        if (is_string($name) && in_array($name, self::ROOT_ROUTES, true)) {
            $model = is_array($parameters) ? reset($parameters) : $parameters;

            if ($model instanceof HasRootPath) {
                $query = is_array($parameters) ? array_filter($parameters, fn ($value, $key) => is_string($key), ARRAY_FILTER_USE_BOTH) : [];
                $path = $model->rootPath(app()->getLocale());
                $url = $this->to(Locales::prefix(app()->getLocale()).$path);

                $url = $absolute ? $url : Str::after($url, $this->formatRoot($this->formatScheme()));

                return $query ? $url.'?'.http_build_query($query) : $url;
            }
        }

        if (is_string($name) && ($prefix = Locales::namePrefix(app()->getLocale())) !== '' && Locales::ofRouteName($name) === Locales::DEFAULT && $this->routes->hasNamedRoute($prefix.$name)) {
            $name = $prefix.$name;
        }

        return parent::route($name, $parameters, $absolute);
    }

    public function format($root, $path, $route = null)
    {
        $url = parent::format($root, $path, $route);

        return $this->wantsSlash($path, $route) ? $url.'/' : $url;
    }

    private function wantsSlash(string $path, $route): bool
    {
        if ($route !== null && $route->getAction('storefront') !== true) {
            return false;
        }

        $trimmed = trim($path, '/');

        if ($trimmed === '') {
            return true;
        }

        $first = Str::before($trimmed, '/');

        if (in_array($first, self::NO_SLASH, true)) {
            return false;
        }

        return ! str_contains(Str::afterLast($trimmed, '/'), '.');
    }

    /**
     * Signed links (password, verification, review, gift card) are signed
     * with their trailing slash; Request::url() drops it, so the check uses
     * the path as requested.
     */
    public function hasCorrectSignature(Request $request, $absolute = true, Closure|array $ignoreQuery = [])
    {
        if (parent::hasCorrectSignature($request, $absolute, $ignoreQuery)) {
            return true;
        }

        $signature = $request->query('signature');

        if (! is_string($signature)) {
            return false;
        }

        $url = $absolute
            ? $request->getSchemeAndHttpHost().$request->getBaseUrl().$request->getPathInfo()
            : '/'.ltrim($request->getPathInfo(), '/');

        $queryString = collect(explode('&', (string) $request->server->get('QUERY_STRING')))
            ->reject(function (string $parameter) use ($ignoreQuery): bool {
                $parameter = Str::before($parameter, '=');

                if ($parameter === 'signature') {
                    return true;
                }

                return $ignoreQuery instanceof Closure ? $ignoreQuery($parameter) : in_array($parameter, $ignoreQuery, true);
            })
            ->join('&');

        $original = rtrim($url.'?'.$queryString, '?');
        $keys = call_user_func($this->keyResolver);

        foreach (is_array($keys) ? $keys : [$keys] as $key) {
            if (hash_equals(hash_hmac('sha256', $original, $key), $signature)) {
                return true;
            }
        }

        return false;
    }
}
