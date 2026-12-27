<?php

namespace App\Http\Middleware;

use App\Support\Localization\Locales;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The panel speaks the language of the signed-in staff member (users.locale:
 * tr or en; the user menu switches it). Before sign-in, and for anyone
 * whose language is not one the panel is written in (Locales::panel():
 * a customer language such as German has no panel), it stays Turkish.
 */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (is_string($locale) && Locales::hasPanel($locale)) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
            CarbonImmutable::setLocale($locale);
        }

        return $next($request);
    }
}
