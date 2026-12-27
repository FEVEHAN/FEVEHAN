<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Auth\AuthLinks;
use App\Domain\Auth\ExpiredLink;
use App\Domain\Auth\SignInRecorder;
use App\Domain\Orders\OrderAccess;
use App\Http\Requests\Auth\ActivateAccountRequest;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * The account an order opened (pages_account.activate_account; decision
 * 0106): the signed link from the account-created e-mail (seven days,
 * AuthLinks::activateAccount) lets the customer set the first password;
 * once set, the link is spent. The link proves the address, so it is
 * verified then; the e-mail marketing consent is recorded if ticked. The
 * aside shows the latest order and the points it brings.
 */
class ActivateAccountController
{
    public function show(Request $request): View|Response
    {
        $user = $this->user($request);

        if ($user === null) {
            return ExpiredLink::response($request);
        }

        OrderAccess::keepSignedAcrossLanguages($request, 'activate-account', ['t' => (string) $request->query('t')]);

        $order = $user->orders()
            ->with('items.product.images')
            ->latest('placed_at')
            ->latest('id')
            ->first();

        return view('pages.auth.activate-account', ['email' => $user->email, 'order' => $order]);
    }

    public function store(ActivateAccountRequest $request): RedirectResponse|Response
    {
        $user = $this->user($request);

        if ($user === null) {
            return ExpiredLink::response($request);
        }

        $verified = $user->email_verified_at === null;
        $consent = $request->boolean('marketing_consent');

        $user->forceFill(array_filter([
            'password' => (string) $request->validated('password'),
            'password_changed_at' => now(),
            'email_verified_at' => $user->email_verified_at ?? now(),
            'marketing_email' => $consent ?: null,
            'marketing_consented_at' => $consent ? now() : null,
        ], fn (mixed $value): bool => $value !== null))->save();

        if ($verified) {
            event(new Verified($user));
        }

        if (Auth::id() !== $user->getKey()) {
            SignInRecorder::method('activation');
            Auth::login($user);
        }

        return redirect()->route('account', status: 303)->with('status', __('Şifreniz kaydedildi; hesabınız artık sizin.'));
    }

    private function user(Request $request): ?User
    {
        return $request->hasValidSignature() ? AuthLinks::userForActivation($request) : null;
    }
}
