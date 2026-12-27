<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Orders\OrderAccess;
use App\Enums\CouponSource;
use App\Events\NewsletterConfirmed;
use App\Events\NewsletterSubscribed;
use App\Http\Middleware\PrelaunchLock;
use App\Http\Requests\Shop\NewsletterSubscribeRequest;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * The newsletter (pages_promo.py › newsletter, pages_system.py ›
 * newsletter_confirm): double opt-in. The sign-up (this page, the footer,
 * the launch page) records the consent and sends the confirmation link
 * (NewsletterSubscribed → newsletter-confirm e-mail); the link confirms
 * the address once (NewsletterConfirmed → the welcome e-mail with the
 * code). The answer to a sign-up is the same whether the address was new,
 * waiting or already confirmed, so the form tells no one who is
 * subscribed.
 */
class NewsletterController
{
    /** The session flag of a sign-up just sent (one request). */
    public const SENT = 'newsletter_sent';

    /** The session flag of a confirmation link that did not work (one request). */
    public const LINK_INVALID = 'newsletter_link_invalid';

    /** A new confirmation e-mail goes out at most this often for the same address. */
    public const RESEND_MINUTES = 2;

    public function show(Request $request): Response
    {
        $response = response()->view('pages.shop.newsletter', [
            'sent' => (bool) $request->session()->get(self::SENT),
            'linkInvalid' => (bool) $request->session()->get(self::LINK_INVALID),
        ]);

        // The answer to this visitor's own sign-up is not shared.
        if ($request->session()->hasAny([self::SENT, self::LINK_INVALID, 'errors'])) {
            $response->headers->set('X-Page-Kind', 'private');
        }

        return $response;
    }

    public function store(NewsletterSubscribeRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $subscriber = NewsletterSubscriber::query()->forEmail($validated['email'])->first();

        if ($subscriber === null) {
            $subscriber = NewsletterSubscriber::query()->create([
                'email' => $validated['email'],
                'first_name' => $validated['first_name'] ?? null,
                'user_id' => User::query()->where('email', $validated['email'])->value('id'),
                'locale' => User::languageOf((string) $validated['email'], app()->getLocale()),
                'source' => $this->source($request),
                'consented_at' => now(),
                'ip_address' => $request->ip(),
            ]);

            NewsletterSubscribed::dispatch($subscriber);
        } elseif (! $subscriber->isActive()) {
            $recentlySent = $subscriber->confirmed_at === null
                && $subscriber->unsubscribed_at === null
                && $subscriber->consented_at?->greaterThan(now()->subMinutes(self::RESEND_MINUTES));

            if (! $recentlySent) {
                $subscriber->forceFill([
                    'first_name' => $validated['first_name'] ?? $subscriber->first_name,
                    'locale' => User::languageOf((string) $validated['email'], app()->getLocale()),
                    'consented_at' => now(),
                    'confirmed_at' => null,
                    'unsubscribed_at' => null,
                    'ip_address' => $request->ip(),
                ])->save();

                NewsletterSubscribed::dispatch($subscriber);
            }
        }

        return redirect()->to($this->backTo($request))
            ->setStatusCode(303)
            ->with(self::SENT, true)
            ->with('status', __('Onay bağlantısı gönderdik. Bağlantıya basmadan size kampanya e-postası göndermeyiz; bağlantı 7 gün geçerlidir.'));
    }

    /**
     * The link in the newsletter-confirm e-mail (NewsletterSubscriber::
     * confirmUrl()): confirms the address once; a second visit shows the
     * same page without sending the welcome e-mail again. A link that was
     * not signed here, has expired or names no one goes back to the
     * newsletter page with a note.
     */
    public function confirm(Request $request): Response|RedirectResponse
    {
        $subscriber = filled($request->query('t')) && $request->hasValidSignature()
            ? NewsletterSubscriber::query()->where('token', (string) $request->query('t'))->first()
            : null;

        if ($subscriber === null) {
            return redirect()->route('newsletter')->setStatusCode(303)->with(self::LINK_INVALID, true);
        }

        if ($subscriber->confirmed_at === null || $subscriber->unsubscribed_at !== null) {
            DB::transaction(function () use ($subscriber): void {
                $user = $subscriber->user ?? User::query()->where('email', $subscriber->email)->first();

                $subscriber->forceFill([
                    'confirmed_at' => now(),
                    'unsubscribed_at' => null,
                    'user_id' => $user?->getKey(),
                ])->save();

                $user?->forceFill([
                    'marketing_email' => true,
                    'marketing_consented_at' => $user->marketing_consented_at ?? $subscriber->consented_at ?? now(),
                ])->save();
            });

            NewsletterConfirmed::dispatch($subscriber);
        }

        OrderAccess::keepSignedAcrossLanguages($request, 'newsletter-confirm', ['t' => (string) $request->query('t')]);

        return response()->view('pages.shop.newsletter-confirm', [
            'subscriber' => $subscriber,
            'welcome' => $this->welcomeCoupon(),
            'sender' => (string) (config('shop.newsletter_from') ?: config('mail.from.address')),
            'preferencesUrl' => NewsletterSubscriber::preferencesUrl($subscriber->email),
        ]);
    }

    /** The welcome code every confirmed subscriber gets (HOSGELDIN10). */
    private function welcomeCoupon(): ?Coupon
    {
        return Coupon::query()
            ->active()
            ->where('source', CouponSource::Newsletter)
            ->whereNull('user_id')
            ->orderBy('id')
            ->first();
    }

    /** Where the address came from: the launch page, this page or the footer of any page. */
    private function source(Request $request): string
    {
        if ($this->isPrelaunch($request)) {
            return 'coming-soon';
        }

        $previous = rtrim((string) parse_url(URL::previous(), PHP_URL_PATH), '/');
        $newsletter = collect(Locales::all())
            ->map(fn (string $locale): string => rtrim((string) parse_url(Locales::in($locale, fn (): string => route('newsletter')), PHP_URL_PATH), '/'))
            ->all();

        return in_array($previous, $newsletter, true) ? 'newsletter' : 'footer';
    }

    /**
     * The newsletter page answers every sign-up (its alert says what comes
     * next); before launch it is closed, so the launch page the form was
     * sent from answers instead.
     */
    private function backTo(Request $request): string
    {
        return $this->isPrelaunch($request) ? URL::previous(route('home')) : route('newsletter');
    }

    /** The store is still behind the launch page for this visitor (PrelaunchLock). */
    private function isPrelaunch(Request $request): bool
    {
        return (bool) config('shop.prelaunch.enabled')
            && $request->session()->get(PrelaunchLock::SESSION_KEY) !== true
            && ! $request->user()?->is_admin;
    }
}
