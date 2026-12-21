<?php

namespace App\View\Composers;

use App\Support\Localization\Locales;
use Illuminate\View\View;

/**
 * An error page for an address no route matched (a 404 under /en/) runs
 * without the storefront middleware, so the language was never set: it is
 * read from the address's first segment, and the page answers in the
 * language the visitor was reading.
 */
class ErrorLocaleComposer
{
    public function compose(View $view): void
    {
        if (request()->route() !== null) {
            return;
        }

        $segment = request()->segment(1);

        if (in_array($segment, Locales::all(), true) && $segment !== app()->getLocale()) {
            app()->setLocale($segment);
        }
    }
}
