<?php

namespace App\Http\Controllers\Shop;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The display currency (Dil ve Para Birimi › Para Birimi; component API ›
 * Language And Currency): POST /para-birimi/, /en/currency/. The choice is
 * kept in the session (`currency`, one of config('shop.currencies')) and
 * the visitor goes back to the page they were on; prices are still charged
 * in Turkish lira, the other currencies are shown as an estimate.
 */
class CurrencyController
{
    public function __invoke(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys((array) config('shop.currencies')))],
        ]);

        $request->session()->put('currency', $validated['currency']);

        return redirect()->back(303);
    }
}
