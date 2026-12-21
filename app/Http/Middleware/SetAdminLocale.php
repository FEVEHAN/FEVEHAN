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
 * whose language is not one of the shop's, it stays Turkish.
 */
class SetAdminLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()?->locale;

        if (in_array($locale, Locales::all(), true)) {
            app()->setLocale($locale);
            Carbon::setLocale($locale);
            CarbonImmutable::setLocale($locale);
        }

        return $next($request);
    }
}
