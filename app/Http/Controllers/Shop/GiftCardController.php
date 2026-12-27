<?php

namespace App\Http\Controllers\Shop;

use App\Http\Requests\Shop\GiftCardBalanceRequest;
use App\Models\GiftCard;
use App\View\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gift card balance (pages_promo.py › gift_card_balance, decision 0096):
 * the code beside the answer. The check is a POST (PRG): the card found is
 * flashed to the session, never written into the address, and the page
 * shows the card, what is left of what was loaded, the expiry and the
 * history. Five wrong codes in a row pause the check for fifteen minutes
 * (the form says so), on top of the route's throttle:discount.
 */
class GiftCardController
{
    /** Wrong codes in a row before the check pauses. */
    public const MAX_ATTEMPTS = 5;

    /** How long the check pauses after them. */
    public const LOCK_MINUTES = 15;

    /** The session key of the card just checked (one request). */
    public const SESSION_KEY = 'gift_card_balance';

    public function balance(Request $request, Storefront $storefront): Response
    {
        $id = $request->session()->get(self::SESSION_KEY);
        $card = $id ? GiftCard::query()->with('transactions.order')->find($id) : null;

        $response = response()->view('pages.shop.gift-card-balance', [
            'card' => $card,
            'code' => $card?->code,
            'giftCardUrl' => $storefront->giftCard()?->url,
        ]);

        // A checked card or a refused code is this visitor's own answer.
        if ($card || $request->session()->has('errors')) {
            $response->headers->set('X-Page-Kind', 'private');
        }

        return $response;
    }

    public function check(GiftCardBalanceRequest $request): RedirectResponse
    {
        $key = 'gift-card-balance:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages([
                'code' => trans_choice(
                    '{1} Çok fazla hatalı deneme yapıldı. :count dakika sonra yeniden deneyin.|[2,*] Çok fazla hatalı deneme yapıldı. :count dakika sonra yeniden deneyin.',
                    $minutes = max(1, (int) ceil(RateLimiter::availableIn($key) / 60)),
                    ['count' => $minutes],
                ),
            ]);
        }

        $code = $request->code();
        $card = $code !== null ? GiftCard::query()->forCode($code)->where('is_active', true)->first() : null;

        if ($card === null) {
            RateLimiter::hit($key, self::LOCK_MINUTES * 60);

            throw ValidationException::withMessages([
                'code' => __('Bu kodla bir hediye kartı bulamadık. Kodu e-postadaki gibi yazın.'),
            ]);
        }

        RateLimiter::clear($key);

        return redirect()->route('gift-card-balance')
            ->setStatusCode(303)
            ->with(self::SESSION_KEY, $card->getKey());
    }
}
