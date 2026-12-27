<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\AccountSessions;
use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\ExpiredLink;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\TwoFactor;
use App\Events\PasswordChanged;
use App\Events\PasswordResetRequested;
use App\Http\Requests\Auth\EmailOnlyRequest;
use App\Http\Requests\Auth\ResetPasswordRequest;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Forgotten password (pages_account.forgot_password, reset_password): the
 * password broker's token (kept hashed, 60 minutes) travels in the
 * password-reset e-mail (PasswordResetRequested; the link from
 * AuthLinks::resetPassword). The request is answered the same whether
 * the address has an account or not; an account opened with an order and
 * never given a password sets its first one here (decision 0106). A spent
 * or expired link shows link-expired. The new password signs the customer
 * in, verifies the address (the link proved it) and, unless the box was
 * cleared, signs every other device out. With two-step verification on, the
 * second step comes before the account opens (decision 0190).
 */
class PasswordController
{
    public function request(): View
    {
        return view('pages.auth.forgot-password');
    }

    public function email(EmailOnlyRequest $request): RedirectResponse
    {
        $email = (string) $request->validated('email');
        $user = User::query()->where('email', $email)->first();
        $broker = $this->broker();

        if ($user !== null && ! $broker->getRepository()->recentlyCreatedToken($user) && AuthLinks::allowSend($email)) {
            PasswordResetRequested::dispatch($user, $broker->createToken($user));
        }

        return redirect()->route('forgot-password', status: 303)->with('status', trans_choice('{1} Bu adres kayıtlıysa şifre yenileme bağlantısını gönderdik. Bağlantı :minutes dakika geçerlidir.|[0,*] Bu adres kayıtlıysa şifre yenileme bağlantısını gönderdik. Bağlantı :minutes dakika geçerlidir.', (int) (AuthLinks::resetMinutes()), [
            'minutes' => AuthLinks::resetMinutes(),
        ]));
    }

    public function reset(Request $request): View|Response
    {
        $email = Str::lower(trim((string) $request->query('email', '')));
        $token = (string) $request->query('t', '');
        $user = $this->userFor($email, $token);

        if ($user === null) {
            return ExpiredLink::response($request, $email !== '' ? $email : null);
        }

        return view('pages.auth.reset-password', ['email' => $user->email, 'token' => $token]);
    }

    public function update(ResetPasswordRequest $request, AccountSessions $sessions, TwoFactor $twoFactor): RedirectResponse|Response
    {
        $user = $this->userFor((string) $request->validated('email'), (string) $request->validated('token'));

        if ($user === null) {
            return ExpiredLink::response($request, (string) $request->validated('email'));
        }

        $user->forceFill([
            'password' => (string) $request->validated('password'),
            'password_changed_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'remember_token' => Str::random(60),
        ])->save();

        $this->broker()->deleteToken($user);

        if ($request->boolean('logout_other_devices')) {
            $sessions->endAll($user);
        }

        PasswordChanged::dispatch($user);
        event(new PasswordReset($user));

        if ($user->hasTwoFactor()) {
            $twoFactor->hold($request->session(), $user, false);

            return redirect()->route('two-factor', status: 303);
        }

        SignInRecorder::method('reset');
        Auth::login($user);

        return redirect()->route('account', status: 303)->with('status', __('Yeni şifreniz kaydedildi; giriş yaptınız.'));
    }

    private function userFor(string $email, string $token): ?User
    {
        if ($email === '' || $token === '') {
            return null;
        }

        $user = User::query()->where('email', $email)->first();

        return $user !== null && $this->broker()->tokenExists($user, $token) ? $user : null;
    }

    private function broker(): PasswordBroker
    {
        /** @var PasswordBroker */
        return Password::broker();
    }
}
