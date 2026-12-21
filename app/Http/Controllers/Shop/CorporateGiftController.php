<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Analytics\Ga4;
use App\Events\CorporateQuoteSubmitted;
use App\Http\Requests\Shop\CorporateQuoteRequest;
use App\Models\CorporateQuote;
use App\View\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Corporate gifts (/kurumsal-hediye/; pages_promo.py › corporate_gifts;
 * decision 0096): the figures a buyer asks first, why us, how it works,
 * prices by quantity (config('shop.corporate_tiers')), the quote form with
 * a direct line beside it, the questions.
 *
 * store: the request becomes a CorporateQuote (KRM-2026-000012, numbered on
 * create) and CorporateQuoteSubmitted is dispatched (e-mail
 * corporate-quote-received). 303 back to the form (#teklif), which then
 * says the request arrived and gives its number.
 */
class CorporateGiftController
{
    public function show(Storefront $storefront): View
    {
        return view('pages.shop.corporate-gifts', [
            'tiers' => (array) config('shop.corporate_tiers'),
            'storefront' => $storefront,
            'earliest' => CorporateQuoteRequest::earliestDelivery(),
        ]);
    }

    public function store(CorporateQuoteRequest $request): RedirectResponse
    {
        $quote = CorporateQuote::query()->create([
            'user_id' => $request->user()?->getKey(),
            'company' => $request->validated('company'),
            'name' => $request->validated('name'),
            'email' => mb_strtolower((string) $request->validated('email')),
            'phone' => $request->phoneE164(),
            'phone_country' => $request->phoneE164() !== null ? $request->validated('phone_country') : null,
            'quantity' => $request->quantity(),
            'budget_per_person' => $request->budgetInKurus(),
            'delivery_date' => $request->validated('delivery_date'),
            'logo_print' => $request->boolean('logo_print'),
            'products' => array_values(array_unique((array) $request->validated('products', []))),
            'message' => $request->validated('message'),
            'locale' => app()->getLocale(),
            'ip_address' => $request->ip(),
        ]);

        CorporateQuoteSubmitted::dispatch($quote);
        Ga4::flash('generate_lead', ['lead_source' => 'corporate-gifts']);

        return redirect()->to(route('corporate-gifts').'#teklif', 303)
            ->with('status', __('Kurumsal hediye talebinizi aldık. Kurumsal satış ekibimiz 1 iş günü içinde size teklif gönderecek.'))
            ->with('quote_number', $quote->number);
    }
}
