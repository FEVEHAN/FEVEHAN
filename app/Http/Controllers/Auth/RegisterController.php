<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\PersonName;
use App\Domain\Auth\SignInRecorder;
use App\Events\AccountRegistered;
use App\Events\EmailVerificationRequested;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Register (pages_account.register): the account opens at once (customer
 * number MUS-…), the member is signed in and the verification link goes
 * to the address (EmailVerificationRequested, 24 hours); the welcome
 * e-mail follows AccountRegistered. A ticked marketing box is recorded
 * with its date for İYS (e-mail and SMS, as the box says).
 */
class RegisterController
{
    public function show(): View
    {
        return view('pages.auth.register');
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        $consent = $request->boolean('marketing_consent');
        $phone = $request->phoneE164();

        $user = DB::transaction(function () use ($request, $consent, $phone): User {
            $user = new User;
            $user->forceFill(PersonName::split((string) $request->validated('name')) + [
                'email' => (string) $request->validated('email'),
                'phone' => $phone,
                'phone_country' => $phone !== null ? (string) $request->validated('phone_country') : null,
                'password' => (string) $request->validated('password'),
                'password_changed_at' => now(),
                'locale' => app()->getLocale(),
                'marketing_email' => $consent,
                'marketing_sms' => $consent,
                'marketing_consented_at' => $consent ? now() : null,
            ])->save();

            return $user;
        });

        AccountRegistered::dispatch($user);
        EmailVerificationRequested::dispatch($user);

        SignInRecorder::method('register');
        Auth::login($user);

        return redirect()->route('account', status: 303)->with('status', trans_choice('{1} Hesabınız açıldı. :email adresine doğrulama bağlantısı gönderdik; bağlantı :hours saat geçerlidir.|[0,*] Hesabınız açıldı. :email adresine doğrulama bağlantısı gönderdik; bağlantı :hours saat geçerlidir.', (int) (AuthLinks::VERIFY_HOURS), [
            'email' => $user->email,
            'hours' => AuthLinks::VERIFY_HOURS,
        ]));
    }
}
