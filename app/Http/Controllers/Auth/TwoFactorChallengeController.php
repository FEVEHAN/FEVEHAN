<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * The second step of a sign-in (pages_account.two_factor): the six-digit
 * code of the authenticator app, or one of the recovery codes. The
 * customer got here with a right password (LoginController holds them in
 * the session for ten minutes); nobody is signed in until a code is
 * right. Limiter "code" stops guessing. A code is refused with one
 * sentence that does not say which kind was wrong.
 */
class TwoFactorChallengeController
{
    public function show(Request $request, TwoFactor $twoFactor): View|RedirectResponse
    {
        if ($twoFactor->pending($request->session()) === null) {
            return redirect()->route('login', status: 303);
        }

        return view('pages.auth.two-factor', ['recovery' => $request->boolean('kurtarma') || $request->boolean('recovery')]);
    }

    public function store(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $held = $twoFactor->pending($request->session());

        if ($held === null) {
            return redirect()->route('login', status: 303)
                ->withErrors(['credentials' => __('Süre doldu. E-posta adresiniz ve şifrenizle yeniden girin.')]);
        }

        $recovery = $request->filled('recovery_code');
        $request->validate($recovery
            ? ['recovery_code' => ['required', 'string', 'max:32']]
            : ['code' => ['required', 'string', 'max:12']], [
                'code.required' => __('Doğrulama uygulamasındaki 6 haneli kodu yazın.'),
                'recovery_code.required' => __('Kurtarma kodunuzu yazın.'),
            ]);

        $right = $recovery
            ? $twoFactor->verifyRecoveryCode($held['user'], (string) $request->input('recovery_code'))
            : $twoFactor->verifyCode($held['user'], (string) $request->input('code'));

        if (! $right) {
            return redirect()->route('two-factor', $recovery ? ['kurtarma' => 1] : [], 303)
                ->withErrors([$recovery ? 'recovery_code' : 'code' => $recovery
                    ? __('Kurtarma kodu yanlış ya da daha önce kullanılmış.')
                    : __('Kod yanlış ya da süresi doldu. Uygulamadaki yeni kodu yazın.')]);
        }

        $twoFactor->release($request->session());
        SignInRecorder::method($recovery ? 'recovery' : 'password');
        Auth::login($held['user'], $held['remember']);

        return redirect()->intended(route('account'), 303);
    }
}
