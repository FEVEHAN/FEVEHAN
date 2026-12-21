<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\TwoFactor;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Sign in and out (pages_account.login). A refused sign-in says only that
 * the address or the password is wrong, never which (50-security.md); the
 * limiter "login" stops guessing. The guard renews the session id on
 * sign-in (no fixation); the guest's cart joins the account's
 * (MergeCartOnLogin) and the sign-in is written down (RecordSignIn).
 * With two-step verification on, a right password only holds the customer
 * (TwoFactor::hold) and sends them to the second step
 * (TwoFactorChallengeController); a passkey (PasskeyController) needs none.
 */
class LoginController
{
    public function show(): View
    {
        return view('pages.auth.login');
    }

    public function store(LoginRequest $request, TwoFactor $twoFactor): RedirectResponse
    {
        SignInRecorder::method('password');

        if (! Auth::once($request->credentials())) {
            return redirect()->route('login')
                ->withInput($request->only('email', 'remember'))
                ->withErrors(['credentials' => __('E-posta adresi ya da şifre yanlış. Siparişle açılan bir hesabınız varsa önce “Şifremi Unuttum” ile şifre belirleyin.')])
                ->setStatusCode(303);
        }

        /** @var User $user */
        $user = Auth::user();

        // The password is right; with two-step verification on, the second step comes before the account opens.
        if ($user->hasTwoFactor()) {
            Auth::forgetUser();
            $twoFactor->hold($request->session(), $user, $request->boolean('remember'));

            return redirect()->route('two-factor', status: 303);
        }

        Auth::login($user, $request->boolean('remember'));

        return redirect()->intended(route('account'), 303);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        /* Only "cache": "storage" would also wipe the cookie choice and the service worker (docs/10-design-system/70-pwa.md). */
        return redirect()->route('home', status: 303)->header('Clear-Site-Data', '"cache"');
    }
}
