<?php

namespace App\View;

use App\Support\Localization\Locales;
use App\Support\RoutePlan;
use Illuminate\Routing\Route;
use Illuminate\Support\HtmlString;

/**
 * Prerender on hover (design-system/src/shell.py › PRERENDER): an
 * allow-list of public pages only. A prerendered GET must never change
 * anything (unsubscribe, confirm, log out) and personal pages must not be
 * fetched ahead, so the list names the home page, the gift guide, the scent
 * notes, the blog, about, the FAQ, help, shipping and returns, campaigns and
 * the sale, plus the root namespace (categories and products, /<slug>/ and
 * /<slug>/<child>/) minus every address the route files reserve.
 */
final class SpeculationRules
{
    /** Single public pages, by route name. */
    private const PAGES = ['home', 'gift-guide', 'about', 'faq', 'help', 'shipping-returns', 'campaigns', 'outlet'];

    /** Sections prerendered with every page under them: the scent notes list and the blog. */
    private const SECTIONS = ['scent-notes', 'journal'];

    /** First path segments that are never a slug (routes/web.php › the slug route). */
    private const NOT_SLUGS = ['admin', 'livewire', 'filament', 'storage', 'build', 'up', 'horizon', 'assets', 'js', 'css'];

    /** @var array<string, string> */
    private static array $rules = [];

    /** The rules of a language as JSON for <script type="speculationrules">. */
    public static function for(string $locale): HtmlString
    {
        return new HtmlString(self::$rules[$locale] ??= self::build($locale));
    }

    private static function build(string $locale): string
    {
        $english = $locale !== Locales::DEFAULT;
        $prefix = $english ? '/'.$locale.'/' : '/';
        $path = fn (string $name): string => (string) (parse_url(Locales::in($locale, fn (): string => route($name)), PHP_URL_PATH) ?: '/');

        $pages = array_map($path, self::PAGES);
        $sections = array_map(fn (string $name): string => $path($name).'*', self::SECTIONS);

        $reserved = RoutePlan::storefront()
            ->filter(fn (Route $route): bool => str_starts_with($route->uri(), $locale.'/') === $english)
            ->reject(fn (Route $route): bool => in_array($route->getName(), ['slug', $locale.'.slug'], true))
            ->map(fn (Route $route): string => explode('/', $english ? substr($route->uri(), strlen($locale) + 1) : $route->uri())[0])
            ->merge(self::NOT_SLUGS)
            ->merge($english ? [] : array_diff(Locales::all(), [Locales::DEFAULT]))
            ->filter(fn (string $segment): bool => $segment !== '' && ! str_contains($segment, '{'))
            ->unique()
            ->sort()
            ->map(fn (string $segment): string => $prefix.$segment.'/*')
            ->values()
            ->all();

        $rules = ['prerender' => [[
            'where' => ['or' => [
                ['href_matches' => [...$pages, ...$sections]],
                ['and' => [
                    ['href_matches' => [$prefix.':slug/', $prefix.':slug/:child/']],
                    ['not' => ['href_matches' => $reserved]],
                ]],
            ]],
            'eagerness' => 'moderate',
        ]]];

        return json_encode($rules, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
