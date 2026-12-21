<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\ExpiredLink;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\WelcomeCoupon;
use App\Enums\CouponSource;
use App\Events\EmailVerificationRequested;
use App\Events\PasswordResetRequested;
use App\Http\Requests\Auth\EmailOnlyRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * E-mail links (pages_account.email_verified, link_expired). The
 * verification link (signed, 24 hours, AuthLinks::verifyEmail) verifies
 * the address once and signs the customer in when no one is signed in on
 * this device; a new member gets the welcome code then (WelcomeCoupon). A
 * link that fails shows link-expired, whose form sends the right fresh
 * link for the account's state: a password link for an account without a
 * password (it verifies too), a verification link for an unverified
 * address, otherwise a password link; the same answer for every address,
 * at most three links a day for one address.
 */
class EmailVerificationController
{
    public function __invoke(Request $request): View|Response
    {
        $user = $request->hasValidSignature() ? AuthLinks::userForVerification($request) : null;

        if ($user === null) {
            return ExpiredLink::response($request);
        }

        if ($user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
            event(new Verified($user));
            app(WelcomeCoupon::class)->grant($user);
        }

        if (! Auth::check()) {
            SignInRecorder::method('verification');
            Auth::login($user);
        }

        return view('pages.auth.email-verified', [
            'email' => $user->email,
            'coupon' => $user->coupons()->where('source', CouponSource::Welcome)->where('used_count', 0)->first(),
        ]);
    }

    public function expired(): View
    {
        return view('pages.auth.link-expired', ['email' => null]);
    }

    public function resend(EmailOnlyRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && AuthLinks::allowSend($email)) {
            if ($user->hasPassword() && $user->email_verified_at === null) {
                EmailVerificationRequested::dispatch($user);
            } else {
                /** @var PasswordBroker $broker */
                $broker = Password::broker();
                PasswordResetRequested::dispatch($user, $broker->createToken($user));
            }
        }

        return redirect()->route('link-expired', status: 303)->with('link_sent', __('Bu adres kayıtlıysa yeni bağlantıyı gönderdik. Gelen kutunuza ve gereksiz klasörüne bakın.'));
    }

    /** A signed-in customer asks for the verification link again. */
    public function send(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->email_verified_at !== null) {
            return back(303)->with('status', __('E-posta adresiniz zaten doğrulandı.'));
        }

        EmailVerificationRequested::dispatch($user);

        return back(303)->with('status', __(':email adresine doğrulama bağlantısı gönderdik; bağlantı :hours saat geçerlidir.', [
            'email' => $user->email,
            'hours' => AuthLinks::VERIFY_HOURS,
        ]));
    }
}
