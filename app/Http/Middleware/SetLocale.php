<?php

namespace App\Http\Middleware;

use App\Support\Localization\Locales;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The page language comes from the address: no prefix is Turkish, /en/ is
 * English, /de/ German … (decision 0058). Applied by the route group
 * (locale:tr, locale:en …); a language that is off answers 404. The answer
 * names its language (Content-Language) for caches and crawlers.
 */
class SetLocale
{
    public function handle(Request $request, Closure $next, string $locale = 'tr'): Response
    {
        /* A language that is switched off has no pages: its addresses answer 404 (docs/20-architecture/40-urls-and-i18n.md › Diller). */
        abort_unless(Locales::isActive($locale), 404);

        Locales::reset();
        app()->setLocale($locale);
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        $response = $next($request);

        if (! $response->headers->has('Content-Language')) {
            $response->headers->set('Content-Language', $locale);
        }

        return $response;
    }
}
