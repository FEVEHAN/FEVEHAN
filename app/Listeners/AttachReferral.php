<?php

namespace App\Listeners;

use App\Domain\Loyalty\Referrals;
use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * A visitor who came through an invitation link and then signs up or signs
 * in is tied to the referrer and gets the first-order coupon (Referrals).
 * The kept code is dropped afterwards either way.
 */
class AttachReferral
{
    public function __construct(private Referrals $referrals, private Request $request) {}

    public function handle(Registered|Login $event): void
    {
        $user = $event->user;
        $code = $this->referrals->codeFrom($this->request);

        if (! $user instanceof User || $code === null || $user->is_admin) {
            return;
        }

        $referrer = $this->referrals->referrer($code);

        if ($referrer !== null) {
            $this->referrals->attach($user, $referrer);
        }

        if ($this->request->hasSession()) {
            $this->request->session()->forget(Referrals::SESSION_KEY);
        }

        Cookie::queue(Cookie::forget(Referrals::COOKIE));
    }
}
