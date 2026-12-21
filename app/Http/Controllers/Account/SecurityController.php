<?php

namespace App\Http\Controllers\Account;

use App\Domain\Auth\AccountSessions;
use App\Domain\Auth\TwoFactor;
use App\Events\PasswordChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ChangePasswordRequest;
use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Güvenlik (pages_member.security): how well the account is protected,
 * the ways in, the devices signed in and the sign-in history (90 days);
 * the password form of Hesap Bilgilerim posts here too. Passkeys
 * (PasskeyController) and two-step verification (TwoFactorController)
 * are shown here and changed there.
 */
class SecurityController extends Controller
{
    /** Sign-in history rows shown. */
    private const HISTORY = 10;

    public function show(Request $request, AccountSessions $sessions, TwoFactor $twoFactor): View
    {
        /** @var User $user */
        $user = $request->user();
        $secret = $user->hasTwoFactor() ? null : $twoFactor->setupSecret($request->session());

        return view('pages.account.account-security', [
            'user' => $user,
            'sessions' => $sessions->list($user, $request),
            'history' => $user->loginActivities()->recent()->limit(self::HISTORY)->get(),
            'blocked' => self::lastBlocked($user),
            'phoneMasked' => ProfileController::maskedPhone($user->phone, $user->phone_country),
            'passkeys' => $user->passkeys()->orderBy('created_at')->get(),
            'setupSecret' => $secret,
            'setupUri' => $secret !== null ? $twoFactor->uri($user, $secret) : null,
            'recoveryLeft' => $user->hasTwoFactor() ? $twoFactor->recoveryCodesLeft($user) : 0,
        ]);
    }

    /** Hesap Bilgilerim › Şifre: the first or a new password. */
    public function password(ChangePasswordRequest $request, AccountSessions $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $first = ! $user->hasPassword();

        $user->forceFill([
            'password' => Hash::make((string) $request->validated('password')),
            'password_changed_at' => now(),
        ])->save();

        $sessions->keepCurrent($user, $request);

        if ($request->boolean('logout_other_devices')) {
            $sessions->endOthers($user, $request);
        }

        PasswordChanged::dispatch($user);

        return redirect()->to(route('profile').'#pf-pw', Response::HTTP_SEE_OTHER)->with('status', $first
            ? __('Şifreniz kaydedildi; artık e-posta adresiniz ve şifrenizle girebilirsiniz.')
            : __('Şifreniz değiştirildi. Değişikliği e-postayla da bildirdik.'));
    }

    /** One other device signed out (sign_out_device: its key), or all others (sign_out_others). */
    public function logoutOthers(Request $request, AccountSessions $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $back = redirect()->to(route('account-security').'#sec-devices', Response::HTTP_SEE_OTHER);

        if ($request->filled('sign_out_device')) {
            return $sessions->endOne($user, $request, (string) $request->input('sign_out_device'))
                ? $back->with('status', __('Cihazdan çıkış yapıldı.'))
                : $back->with('warning', __('Bu cihazın oturumu zaten kapanmış.'));
        }

        $sessions->endOthers($user, $request);

        return $back->with('status', __('Diğer tüm cihazlardan çıkış yapıldı.'));
    }

    /** The refused attempt the page warns about, if any in the history's days. */
    public static function lastBlocked(User $user): ?LoginActivity
    {
        return $user->loginActivities()->recent()->where('succeeded', false)->first();
    }
}
