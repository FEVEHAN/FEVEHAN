<?php

namespace App\Http\Controllers\Account;

use App\Domain\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * Güvenlik › İki Adımlı Doğrulama (Domain\Auth\TwoFactor): start (a secret
 * and its QR code appear on the page), confirm (the app's first code turns
 * it on and the ten recovery codes are shown once), regenerate (new
 * recovery codes) and disable. Regenerating and disabling ask for the
 * password, or for a current code when the account has no password.
 */
class TwoFactorController extends Controller
{
    public function start(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        if ($this->user($request)->hasTwoFactor()) {
            return $this->back();
        }

        $twoFactor->start($request->session());

        return $this->back();
    }

    public function cancel(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $twoFactor->cancel($request->session());

        return $this->back();
    }

    public function confirm(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']], ['code.required' => __('Uygulamadaki 6 haneli kodu yazın.')]);

        $codes = $twoFactor->confirm($this->user($request), $request->session(), (string) $request->input('code'));

        if ($codes === null) {
            return $this->back()->withErrors(['code' => __('Kod yanlış ya da süresi doldu. Uygulamadaki yeni kodu yazın.')]);
        }

        return $this->back()->with('status', __('İki adımlı doğrulama açıldı. Kurtarma kodlarını şimdi kaydedin; bir daha gösterilmez.'))
            ->with('recovery_codes', $codes);
    }

    public function regenerate(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->user($request);

        if (! $this->confirmed($request, $user, $twoFactor)) {
            return $this->back()->withErrors(['confirm' => $this->wrong($user)]);
        }

        return $this->back()->with('status', __('Yeni kurtarma kodları hazır. Eskileri artık çalışmaz; yenilerini şimdi kaydedin.'))
            ->with('recovery_codes', $twoFactor->regenerate($user));
    }

    public function disable(Request $request, TwoFactor $twoFactor): RedirectResponse
    {
        $user = $this->user($request);

        if (! $this->confirmed($request, $user, $twoFactor)) {
            return $this->back()->withErrors(['confirm' => $this->wrong($user)]);
        }

        $twoFactor->disable($user);

        return $this->back()->with('status', __('İki adımlı doğrulama kapatıldı.'));
    }

    private function confirmed(Request $request, User $user, TwoFactor $twoFactor): bool
    {
        $given = (string) $request->input('confirm', '');

        if ($given === '') {
            return false;
        }

        return $user->hasPassword()
            ? Hash::check($given, (string) $user->password)
            : $twoFactor->verifyCode($user, $given);
    }

    private function wrong(User $user): string
    {
        return $user->hasPassword()
            ? __('Şifre yanlış.')
            : __('Kod yanlış ya da süresi doldu.');
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    private function back(): RedirectResponse
    {
        return redirect()->to(route('account-security').'#sec-2fa', Response::HTTP_SEE_OTHER);
    }
}
