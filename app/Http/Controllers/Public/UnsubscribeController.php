<?php

namespace App\Http\Controllers\Public;

use App\Http\Requests\Public\EmailPreferencesRequest;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * E-mail preferences (pages_system.py › unsubscribe): the page behind the
 * link at the foot of every marketing e-mail, no login needed. t is the
 * address, encrypted, in a signed link (NewsletterSubscriber::
 * preferencesUrl()); an unsigned or altered link is refused (403), a link
 * whose address is neither a customer nor a subscriber is 404.
 *
 * A customer's choices live on the account (users.marketing_email,
 * notification_preferences), a subscriber's on the subscription
 * (unsubscribed_at, preferences); when the address is both, both change.
 * Order, shipping, invoice and return e-mails are not affected.
 */
class UnsubscribeController
{
    /** Preferences before anyone has chosen (the template's defaults). */
    public const DEFAULTS = [
        'marketing_frequency' => 'twice',
        'back_in_stock' => true,
        'price_drop' => true,
        'refill' => true,
        'abandoned_cart' => false,
    ];

    public function show(Request $request): View
    {
        abort_unless(filled($request->query('t')) && $request->hasValidSignature(), 403);

        [$email, $user, $subscriber] = $this->owner($request);

        return view('pages.public.unsubscribe', [
            'email' => $email,
            'preferences' => $this->current($user, $subscriber),
            'action' => NewsletterSubscriber::preferencesUrl($email),
        ]);
    }

    public function update(EmailPreferencesRequest $request): RedirectResponse|Response
    {
        [$email, $user, $subscriber] = $this->owner($request);
        $chosen = $request->preferences();
        $reminders = collect($chosen)->except(['marketing_email'])->all();

        DB::transaction(function () use ($user, $subscriber, $chosen, $reminders, $request): void {
            if ($subscriber !== null) {
                $subscriber->forceFill([
                    'preferences' => $reminders,
                    'unsubscribed_at' => $chosen['marketing_email'] ? null : ($subscriber->unsubscribed_at ?? now()),
                    'confirmed_at' => $chosen['marketing_email'] ? ($subscriber->confirmed_at ?? now()) : $subscriber->confirmed_at,
                    'consented_at' => $chosen['marketing_email'] && ! $subscriber->isActive() ? now() : $subscriber->consented_at,
                ])->save();
            }

            if ($user !== null) {
                $stored = (array) ($user->notification_preferences ?? []);

                if ($request->unsubscribesAll()) {
                    $stored['occasions'] = false;
                }

                $user->forceFill([
                    'marketing_email' => $chosen['marketing_email'],
                    'marketing_consented_at' => $chosen['marketing_email'] ? ($user->marketing_email ? $user->marketing_consented_at : now()) : $user->marketing_consented_at,
                    'notification_preferences' => [...$stored, ...$reminders],
                ])->save();
            }
        });

        if ($request->isOneClick()) {
            return response()->noContent();
        }

        return redirect()->to(NewsletterSubscriber::preferencesUrl($email))
            ->setStatusCode(303)
            ->with('status', $request->unsubscribesAll()
                ? __('Tüm pazarlama e-postalarından çıktınız. Sipariş e-postaları gelmeye devam eder.')
                : __('Tercihleriniz kaydedildi.'));
    }

    /**
     * The address the link names, its account and its subscription.
     *
     * @return array{0: string, 1: ?User, 2: ?NewsletterSubscriber}
     */
    private function owner(Request $request): array
    {
        $email = NewsletterSubscriber::emailFromPreferencesToken($request->query('t'));
        abort_if($email === null, 404);

        $user = User::query()->where('email', $email)->first();
        $subscriber = NewsletterSubscriber::query()->forEmail($email)->first();
        abort_if($user === null && $subscriber === null, 404);

        return [$email, $user, $subscriber];
    }

    /**
     * What the switches show now: the account's choices first, then the
     * subscription's, then the defaults.
     *
     * @return array{marketing_email: bool, marketing_frequency: string, back_in_stock: bool, price_drop: bool, refill: bool, abandoned_cart: bool}
     */
    private function current(?User $user, ?NewsletterSubscriber $subscriber): array
    {
        $stored = [
            ...self::DEFAULTS,
            ...collect((array) ($subscriber?->preferences ?? []))->only(array_keys(self::DEFAULTS))->all(),
            ...collect((array) ($user?->notification_preferences ?? []))->only(array_keys(self::DEFAULTS))->all(),
        ];

        return [
            'marketing_email' => $user !== null ? (bool) $user->marketing_email : (bool) $subscriber?->isActive(),
            'marketing_frequency' => in_array($stored['marketing_frequency'], EmailPreferencesRequest::FREQUENCIES, true) ? $stored['marketing_frequency'] : self::DEFAULTS['marketing_frequency'],
            'back_in_stock' => (bool) $stored['back_in_stock'],
            'price_drop' => (bool) $stored['price_drop'],
            'refill' => (bool) $stored['refill'],
            'abandoned_cart' => (bool) $stored['abandoned_cart'],
        ];
    }
}
