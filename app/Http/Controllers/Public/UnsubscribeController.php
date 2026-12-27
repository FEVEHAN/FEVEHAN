<?php

namespace App\Http\Controllers\Public;

use App\Domain\Notifications\MessagePreferences;
use App\Domain\Notifications\Notifier;
use App\Domain\Orders\OrderAccess;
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
 * Both are read through MessagePreferences, as the e-mails do. Order,
 * shipping, invoice and return e-mails are not affected.
 */
class UnsubscribeController
{
    public function __construct(private readonly Notifier $notifier) {}

    public function show(Request $request): View
    {
        abort_unless(filled($request->query('t')) && $request->hasValidSignature(), 403);

        [$email, $user, $subscriber] = $this->owner($request);

        OrderAccess::keepSignedAcrossLanguages($request, 'unsubscribe', ['t' => (string) $request->query('t')]);

        return view('pages.public.unsubscribe', [
            'email' => $email,
            'preferences' => ['marketing_email' => $this->notifier->hasMarketingConsent($email, $user)] + MessagePreferences::of($user, $subscriber),
            'reminders' => $this->reminders($user),
            'action' => NewsletterSubscriber::preferencesUrl($email),
        ]);
    }

    public function update(EmailPreferencesRequest $request): RedirectResponse|Response
    {
        [$email, $user, $subscriber] = $this->owner($request);
        $chosen = $request->preferences();
        /* Leaving everything turns every switch off; otherwise only the ones on the page change. */
        $kept = collect($chosen)
            ->except(['marketing_email', ...($request->unsubscribesAll() ? [] : array_diff(EmailPreferencesRequest::REMINDERS, $this->reminders($user)))])
            ->all();

        DB::transaction(function () use ($user, $subscriber, $chosen, $kept): void {
            if ($subscriber !== null) {
                $subscriber->forceFill([
                    'preferences' => [...(array) ($subscriber->preferences ?? []), ...$kept],
                    'unsubscribed_at' => $chosen['marketing_email'] ? null : ($subscriber->unsubscribed_at ?? now()),
                    'confirmed_at' => $chosen['marketing_email'] ? ($subscriber->confirmed_at ?? now()) : $subscriber->confirmed_at,
                    'consented_at' => $chosen['marketing_email'] && ! $subscriber->isActive() ? now() : $subscriber->consented_at,
                ])->save();
            }

            if ($user !== null) {
                $user->forceFill([
                    'marketing_email' => $chosen['marketing_email'],
                    'marketing_consented_at' => $chosen['marketing_email'] ? ($user->marketing_email ? $user->marketing_consented_at : now()) : $user->marketing_consented_at,
                    'notification_preferences' => [...(array) ($user->notification_preferences ?? []), ...$kept],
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
     * The reminder switches on the page: favourites, refills and important
     * days live on an account; a subscriber without one can only be
     * reminded of a cart.
     *
     * @return list<string>
     */
    private function reminders(?User $user): array
    {
        return $user !== null ? array_values(EmailPreferencesRequest::REMINDERS) : ['abandoned_cart'];
    }
}
