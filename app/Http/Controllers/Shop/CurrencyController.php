<?php

namespace App\Http\Controllers\Shop;

use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The display currency (Dil ve Para Birimi › Para Birimi; component API ›
 * Language And Currency): POST /para-birimi/, /en/currency/. The choice is
 * one of config('shop.currencies') (on, with a rate); it is kept in the
 * session and in a cookie for a year, and the visitor goes back to the
 * page they were on. Prices are still charged in Turkish lira; the other
 * currencies are shown as an estimate beside them (App\Support\Currency).
 * Choosing Turkish lira removes the cookie.
 */
class CurrencyController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys((array) config('shop.currencies')))],
        ], [
            'currency.*' => __('Bu para birimi seçilemiyor. Listeden bir para birimi seçin.'),
        ]);

        $request->session()->put('currency', $validated['currency']);

        $cookie = $validated['currency'] === Currency::BASE
            ? cookie()->forget(Currency::COOKIE)
            : cookie(Currency::COOKIE, $validated['currency'], Currency::COOKIE_MINUTES);

        return redirect()->back(303)->withCookie($cookie);
    }
}
