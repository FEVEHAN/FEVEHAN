<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\DeviceName;
use App\Domain\Auth\RecentLogin;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Auth\WebAuthn;
use App\Events\PasskeyAdded;
use App\Models\Passkey;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Passkeys (js/passkey.js talks to this; ceremonies in Domain\Auth\WebAuthn).
 * Guest: loginOptions and login (the key signs, the customer is in; a
 * passkey is already two factors, so no second step). Signed in: options,
 * store (a new passkey, the passkey-added e-mail) and destroy (the customer's
 * own passkey only). Failures answer 422 with a sentence for the page.
 */
class PasskeyController
{
    public function loginOptions(Request $request, WebAuthn $webAuthn): JsonResponse
    {
        return response()->json($webAuthn->loginOptions($request));
    }

    public function login(Request $request, WebAuthn $webAuthn): JsonResponse
    {
        try {
            $user = $webAuthn->authenticate($request, $request->only('id', 'clientDataJSON', 'authenticatorData', 'signature'));
        } catch (InvalidArgumentException $failure) {
            return response()->json(['message' => $failure->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        SignInRecorder::method('passkey');
        Auth::login($user, true);
        $request->session()->regenerate();

        return response()->json(['redirect' => redirect()->intended(route('account'))->getTargetUrl()]);
    }

    public function options(Request $request, WebAuthn $webAuthn): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! RecentLogin::isFresh($request, $user)) {
            RecentLogin::intend($request, route('account-security').'#sec-methods');

            return response()->json(['message' => __('Güvenliğiniz için önce şifrenizi yeniden yazın.'), 'redirect' => route('password.confirm')], Response::HTTP_LOCKED);
        }

        return response()->json($webAuthn->registrationOptions($user, $request));
    }

    public function store(Request $request, WebAuthn $webAuthn): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! RecentLogin::isFresh($request, $user)) {
            RecentLogin::intend($request, route('account-security').'#sec-methods');

            return response()->json(['message' => __('Güvenliğiniz için önce şifrenizi yeniden yazın.'), 'redirect' => route('password.confirm')], Response::HTTP_LOCKED);
        }
        $device = DeviceName::fromUserAgent($request->userAgent());

        try {
            $passkey = $webAuthn->register($user, $request, $request->only('id', 'clientDataJSON', 'attestationObject'), $device);
        } catch (InvalidArgumentException $failure) {
            return response()->json(['message' => $failure->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        PasskeyAdded::dispatch($user, $passkey->name, $device);
        $request->session()->flash('status', __('Geçiş anahtarı eklendi. Bir sonraki girişte kullanabilirsiniz.'));

        return response()->json(['redirect' => route('account-security').'#sec-methods']);
    }

    public function destroy(Request $request, Passkey $passkey): RedirectResponse
    {
        abort_unless($passkey->user_id === $request->user()?->getKey(), Response::HTTP_NOT_FOUND);

        $passkey->delete();

        return redirect()->to(route('account-security').'#sec-methods', Response::HTTP_SEE_OTHER)
            ->with('status', __('Geçiş anahtarı silindi.'));
    }
}
