<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\LoginCodes;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\TwoFactor;
use App\Http\Requests\Auth\EmailOnlyRequest;
use App\Http\Requests\Auth\LoginCodeRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Sign in without a password (pages_account.verify_code): the address
 * gets a six-digit code (LoginCodes: ten minutes, hashed, five tries);
 * the same page answers whether the address has an account or not. The
 * code proves the inbox, so an unverified address becomes verified. It
 * stands for the password only: with two-step verification on, the second
 * step still comes (decision 0190).
 * Limiters: "code" for the tries, "resend" for new codes.
 */
class LoginCodeController
{
    public function show(LoginCodes $codes): View
    {
        return view('pages.auth.verify-code', [
            'email' => $codes->pendingEmail(),
            'resendIn' => $codes->resendIn(),
        ]);
    }

    public function store(LoginCodeRequest $request, LoginCodes $codes, TwoFactor $twoFactor): RedirectResponse
    {
        if ($codes->pendingEmail() === null) {
            return redirect()->route('verify-code', status: 303)
                ->withErrors(['email' => __('Kodun süresi doldu. Adresinizi yazın; yeni bir kod gönderelim.')]);
        }

        $result = $codes->verify((string) $request->validated('code'));

        if (! $result instanceof User) {
            return redirect()->route('verify-code', status: 303)->withErrors(['code' => $result === 'invalid'
                ? __('Kod yanlış. E-postadaki :length haneli kodu yeniden yazın.', ['length' => LoginCodes::LENGTH])
                : __('Kod yanlış girildi ya da süresi doldu; yeniden denediğinizde yeni kod gelir.')]);
        }

        if ($result->email_verified_at === null) {
            $result->forceFill(['email_verified_at' => now()])->save();
        }

        if ($result->hasTwoFactor()) {
            $twoFactor->hold($request->session(), $result, false);

            return redirect()->route('two-factor', status: 303);
        }

        SignInRecorder::method('code');
        Auth::login($result);

        return redirect()->intended(route('account'), 303);
    }

    /** The first code (the address from the form) or another one (the address waiting). */
    public function resend(EmailOnlyRequest $request, LoginCodes $codes): RedirectResponse
    {
        $email = $request->validated('email') ?: $codes->pendingEmail();

        if (! is_string($email) || $email === '') {
            return redirect()->route('verify-code', status: 303)
                ->withErrors(['email' => __('E-posta adresinizi yazın.')]);
        }

        $again = $codes->pendingEmail() === $email;

        if ($again && $codes->resendIn() > 0) {
            return redirect()->route('verify-code', status: 303);
        }

        $codes->send($email, $request->ip());

        return redirect()->route('verify-code', status: 303)
            ->with('status', $again ? __('Yeni bir kod gönderdik. Önceki kod artık geçersiz.') : null);
    }
}
