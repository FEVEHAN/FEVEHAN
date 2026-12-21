<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\RecentLogin;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

/**
 * "Şifrenizi Yeniden Yazın" (analytics.html › Yeniden Doğrulama): shown when
 * a sensitive change (e-mail, phone, a new passkey) comes more than five
 * minutes after the last sign-in. The right password stamps the session and
 * leads back to where the customer was.
 */
class ConfirmPasswordController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (RecentLogin::isFresh($request, $user)) {
            return redirect()->to(RecentLogin::intended($request, route('account-security')), Response::HTTP_SEE_OTHER);
        }

        return view('pages.auth.confirm-password', ['minutes' => RecentLogin::MINUTES]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $request->validate(['password' => ['required', 'string']], [
            'password.required' => __('Şifrenizi yazın.'),
        ]);

        if (! Hash::check((string) $request->input('password'), (string) $user->password)) {
            return back()->withErrors(['password' => __('Şifre doğru değil.')]);
        }

        RecentLogin::stamp($request);

        return redirect()->to(RecentLogin::intended($request, route('account-security')), Response::HTTP_SEE_OTHER)
            ->withInput(RecentLogin::held($request));
    }
}
