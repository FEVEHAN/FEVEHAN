<?php

namespace App\Support\Localization;

use App\Models\Setting;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Languages of the storefront. Turkish is the source language: no address
 * prefix, always on. Every other language lives under its own prefix
 * (/en/, /de/ …) and can be turned on and off, or added, in the panel
 * (Ayarlar › Diller); the list is the setting "languages" over the defaults
 * of config/shop.php › languages.
 *
 * Two lists matter:
 *  - known(): every language that has routes (on or off);
 *  - all():   the languages that are on. The sitemap, hreflang, feeds,
 *             llms.txt, robots.txt, the language menu and the panel read
 *             this one, so a language that is off leaves no trace there;
 *             its addresses answer 404 (SetLocale).
 *
 * Also holds the language whose routes are being registered (lp()) and the
 * alternate addresses of the current page (language menu, hreflang).
 */
final class Locales
{
    public const DEFAULT = 'tr';

    private const INSTANCE = 'shop.languages';

    private static string $registering = self::DEFAULT;

    /** @var array<string, string>|null */
    private static ?array $alternates = null;

    /** @var array<string, string>|null */
    private static ?array $switchUrls = null;

    /**
     * Every language the shop has, Turkish first.
     *
     * @return array<string, array{name: string, region: string, active: bool}>
     */
    public static function registry(): array
    {
        if (app()->bound(self::INSTANCE)) {
            return app(self::INSTANCE);
        }

        $languages = [];

        foreach ((array) config('shop.languages') as $code => $language) {
            $languages[(string) $code] = [
                'name' => (string) ($language['name'] ?? $code),
                'region' => (string) ($language['region'] ?? ''),
                'active' => (bool) ($language['active'] ?? true),
            ];
        }

        foreach (self::stored() as $code => $language) {
            if (! is_string($code) || ! preg_match('/^[a-z]{2,3}$/', $code) || ! is_array($language)) {
                continue;
            }

            $base = $languages[$code] ?? ['name' => '', 'region' => '', 'active' => false];
            $name = trim((string) ($language['name'] ?? ''));

            $languages[$code] = [
                'name' => $name !== '' ? $name : ($base['name'] !== '' ? $base['name'] : $code),
                'region' => array_key_exists('region', $language) ? trim((string) $language['region']) : $base['region'],
                'active' => (bool) ($language['active'] ?? $base['active']),
            ];
        }

        $languages[self::DEFAULT]['active'] = true;

        /* Turkish first, then the rest as they were added. */
        $ordered = [self::DEFAULT => $languages[self::DEFAULT]] + $languages;

        app()->instance(self::INSTANCE, $ordered);

        return $ordered;
    }

    /** Forgets the list read for this request (after the setting is saved). */
    public static function refresh(): void
    {
        if (app()->bound(self::INSTANCE)) {
            app()->forgetInstance(self::INSTANCE);
        }
    }

    /** @return array<string, mixed> */
    private static function stored(): array
    {
        try {
            $value = Setting::get('languages');
        } catch (Throwable) {
            return [];
        }

        return is_array($value) ? $value : [];
    }

    /**
     * The languages that are on (the ones the site shows), Turkish first.
     *
     * @return array<int, string>
     */
    public static function all(): array
    {
        return array_keys(array_filter(self::registry(), fn (array $language): bool => $language['active']));
    }

    /**
     * Every language that has routes, on or off.
     *
     * @return array<int, string>
     */
    public static function known(): array
    {
        return array_keys(self::registry());
    }

    public static function isKnown(string $code): bool
    {
        return isset(self::registry()[$code]);
    }

    public static function isActive(string $code): bool
    {
        return in_array($code, self::all(), true);
    }

    /**
     * The languages the panel itself can be read in: those of
     * config/shop.php › panel_languages that are on, Turkish first. A
     * language outside this list is a customer language only: the panel
     * manages it and stays in the staff member's own.
     *
     * @return array<int, string>
     */
    public static function panel(): array
    {
        return array_values(array_intersect(self::all(), (array) config('shop.panel_languages', [self::DEFAULT])));
    }

    public static function hasPanel(string $code): bool
    {
        return in_array($code, self::panel(), true);
    }

    /** The languages other than Turkish that are on. @return array<int, string> */
    public static function others(): array
    {
        return array_values(array_diff(self::all(), [self::DEFAULT]));
    }

    /**
     * The languages as select options, code => own name. By default every
     * known language (records keep a language that has been turned off);
     * pass true for the languages that are on.
     *
     * @return array<string, string>
     */
    public static function options(bool $onlyActive = false): array
    {
        $codes = $onlyActive ? self::all() : self::known();

        return array_combine($codes, array_map(fn (string $code): string => self::name($code), $codes));
    }

    /** A language in its own words ("Türkçe", "English"); the code when unknown. */
    public static function name(string $code): string
    {
        return self::registry()[$code]['name'] ?? $code;
    }

    public static function region(string $code): string
    {
        return self::registry()[$code]['region'] ?? '';
    }

    /**
     * A language's name in Turkish ("Almanca"), the panel's source language
     * and a translation key; a language without one keeps its own name.
     */
    public static function turkishName(string $code): string
    {
        return [
            'tr' => 'Türkçe',
            'en' => 'İngilizce',
            'de' => 'Almanca',
            'nl' => 'Felemenkçe',
            'fr' => 'Fransızca',
        ][$code] ?? self::name($code);
    }

    /** The locale a language's words are put in alphabetical order by ("tr_TR", "en_GB", "de"). */
    public static function collation(?string $code = null): string
    {
        $code ??= app()->getLocale();

        return ['tr' => 'tr_TR', 'en' => 'en_GB'][$code] ?? $code;
    }

    /** The Open Graph locale of a language ("tr_TR", "en_GB"); "de" gives "de_DE". */
    public static function ogLocale(string $code): string
    {
        return ['tr' => 'tr_TR', 'en' => 'en_GB'][$code] ?? $code.'_'.strtoupper($code);
    }

    /** The address prefix of a language: "" for Turkish, "en/" for English. */
    public static function prefix(string $code): string
    {
        return $code === self::DEFAULT || ! self::isKnown($code) ? '' : $code.'/';
    }

    /** The route-name prefix of a language: "" for Turkish, "en." for English. */
    public static function namePrefix(string $code): string
    {
        return $code === self::DEFAULT || ! self::isKnown($code) ? '' : $code.'.';
    }

    /** The language a route name belongs to ("en.contact" → "en", "contact" → "tr"). */
    public static function ofRouteName(string $name): string
    {
        $first = strstr($name, '.', true);

        return $first !== false && $first !== self::DEFAULT && self::isKnown($first) ? $first : self::DEFAULT;
    }

    /** A route name without its language prefix. */
    public static function plainRouteName(string $name): string
    {
        $code = self::ofRouteName($name);

        return $code === self::DEFAULT ? $name : substr($name, strlen($code) + 1);
    }

    /** The language an address belongs to, from its first segment ("en/contact" → "en"). */
    public static function ofPath(string $path): string
    {
        $first = explode('/', trim($path, '/'))[0] ?? '';

        return $first !== self::DEFAULT && self::isKnown($first) ? $first : self::DEFAULT;
    }

    public static function registering(): string
    {
        return self::$registering;
    }

    /**
     * Registers the routes of a file once per known language: Turkish with
     * no prefix and plain names, every other language under its prefix with
     * "<code>." names. A language that is off still has its routes; they
     * answer 404 until it is turned on.
     */
    public static function group(callable $routes): void
    {
        /* The other languages first: their routes all start with a prefix,
           so the Turkish root namespace ({slug}), registered last, never
           shadows them. */
        $known = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $known[spl_object_id($route)] = true;
        }

        foreach (array_reverse(self::known()) as $locale) {
            self::$registering = $locale;

            Route::middleware(['web', 'storefront', 'locale:'.$locale])
                ->prefix($locale === self::DEFAULT ? '' : $locale)
                ->name(self::namePrefix($locale))
                ->group(fn () => $routes($locale));
        }

        self::$registering = self::DEFAULT;

        /* Mark the storefront routes: trailing slash in generated URLs, route plan readers. */
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! isset($known[spl_object_id($route)])) {
                $route->action['storefront'] = true;
            }
        }
    }

    /**
     * Pages whose parameters are slugs set their alternates themselves:
     * Locales::setAlternates(['tr' => …, 'en' => …]).
     *
     * @param  array<string, string>  $urls
     */
    public static function setAlternates(array $urls): void
    {
        self::$alternates = $urls;
    }

    /**
     * The language menu's own targets, when they differ from the hreflang
     * addresses: a filtered or ordered list is canonical at its category
     * (setAlternates), yet the language menu keeps the visitor's selection
     * (/mum/once-en-ucuz/ ↔ /en/candles/cheapest-first/).
     *
     * @param  array<string, string>  $urls
     */
    public static function setSwitchUrls(array $urls): void
    {
        self::$switchUrls = $urls;
    }

    /** The address the language menu opens for a language: the same view of the same page. */
    public static function switchUrl(string $locale): string
    {
        if (self::$switchUrls !== null && isset(self::$switchUrls[$locale])) {
            return self::withQuery(self::$switchUrls[$locale]);
        }

        return self::alternate($locale);
    }

    /** Alternates for a root model (product, category, scent); the model is also noted as the page's record, for the untranslated notice. */
    public static function alternatesFor(HasRootPath $model): array
    {
        request()->attributes->set('page_record', $model);

        $urls = [];

        foreach (self::all() as $locale) {
            $urls[$locale] = self::in($locale, fn () => route('product', $model));
        }

        return $urls;
    }

    /**
     * A value in every language the shop knows, code => value: how a stored
     * text is written (an order's note, a coupon's description), so that a
     * language turned on later already has its own.
     *
     * @template T
     *
     * @param  callable(string): T  $value
     * @return array<string, T>
     */
    public static function each(callable $value): array
    {
        $values = [];

        foreach (self::known() as $code) {
            $values[$code] = $value($code);
        }

        return $values;
    }

    /** Runs a callback with the application in another language. */
    public static function in(string $locale, callable $callback): mixed
    {
        $current = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $callback();
        } finally {
            app()->setLocale($current);
        }
    }

    /**
     * The current page in another language, with the query the visitor
     * came with (a search's ?q=, a variant's ?size=, a signed link's ?t=):
     * names and code values of the query are the same in every language.
     * The head reads the path only (canonical and hreflang carry no query).
     */
    public static function alternate(string $locale): string
    {
        if (self::$alternates !== null && isset(self::$alternates[$locale])) {
            return self::withQuery(self::$alternates[$locale]);
        }

        $route = request()->route();
        $name = $route?->getName();

        if (! $route || ! $name) {
            return self::in($locale, fn () => route('home'));
        }

        $name = self::plainRouteName($name);

        /* Only what the address itself carries: a route's defaults (->defaults('page', …)) are not parameters of the address. */
        $parameters = array_intersect_key($route->parameters(), array_flip($route->parameterNames()));

        return self::in($locale, function () use ($name, $parameters): string {
            try {
                return self::withQuery(route($name, $parameters));
            } catch (Throwable) {
                return route('home');
            }
        });
    }

    /** An address with the current request's query string (GET pages only). */
    private static function withQuery(string $url): string
    {
        $query = request()->isMethod('GET') ? (string) request()->getQueryString() : '';

        return $query === '' || str_contains($url, '?') ? $url : $url.'?'.$query;
    }

    public static function reset(): void
    {
        self::$alternates = null;
        self::$switchUrls = null;
    }
}
