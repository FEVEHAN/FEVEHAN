<?php

namespace App\Http\Controllers\Public;

use App\Domain\Loyalty\Referrals;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * The invitation link (/davet/{code}/, routes.py › EXTRA › referral-landing;
 * Hesabım › Puanlarım › “Davet Bağlantınız”): keeps the friend's code in
 * the session and in a cookie for Referrals::COOKIE_DAYS, so signing in or
 * up ties the friend to the referrer (AttachReferral), then goes home with
 * a line saying who invited them. A signed-in visitor is tied at once.
 * Nothing is kept for an unknown code, for one's own link, or for a
 * customer who has already ordered (the discount is for a first order;
 * docs/30-operations/50-loyalty.md).
 */
class ReferralLandingController
{
    public function __invoke(Request $request, Referrals $referrals, string $code): RedirectResponse
    {
        $home = redirect()->route('home');
        $referrer = $referrals->referrer($code);

        if ($referrer === null) {
            return $home;
        }

        $visitor = $request->user();

        if ($visitor !== null && ! $referrals->canBeInvited($visitor, $referrer)) {
            return $home;
        }

        $request->session()->put(Referrals::SESSION_KEY, $referrer->referral_code);

        if ($visitor !== null) {
            $referrals->attach($visitor, $referrer);
        }

        return $home
            ->withCookie(Cookie::make(Referrals::COOKIE, $referrer->referral_code, Referrals::COOKIE_DAYS * 24 * 60, sameSite: 'lax'))
            ->with('status', __(':name sizi davet etti; ilk siparişinizde :amount indirim ödeme adımında kendiliğinden düşer.', [
                'name' => $referrer->first_name,
                'amount' => money((int) config('loyalty.referral_friend_discount')),
            ]));
    }
}
