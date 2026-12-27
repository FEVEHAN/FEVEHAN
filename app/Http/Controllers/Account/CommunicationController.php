<?php

namespace App\Http\Controllers\Account;

use App\Domain\Notifications\MessagePreferences;
use App\Domain\Notifications\Notifier;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CommunicationRequest;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * İletişim Tercihlerim (pages_account.communication): the commercial
 * message consents per channel, recorded with their date (the İYS record
 * is written from users.marketing_* and marketing_consented_at), how
 * often the campaign e-mails come and the personal reminders
 * (notification_preferences, read through MessagePreferences as the
 * e-mails do), and the language of everything the account is sent
 * (users.locale; shown when more than one language is on).
 * Order and security messages are not a matter of consent.
 */
class CommunicationController extends Controller
{
    public function __construct(private readonly Notifier $notifier) {}

    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $emailConsent = $this->notifier->hasMarketingConsent((string) $user->email, $user);

        return view('pages.account.communication', [
            'user' => $user,
            'emailConsent' => $emailConsent,
            'preferences' => MessagePreferences::ofMember($user),
            'consented' => $emailConsent || $user->marketing_sms || $user->marketing_phone,
            'languages' => count(Locales::all()) > 1 && ! $user->is_admin
                ? collect(Locales::all())->map(fn (string $code): array => [$code, Locales::name($code), ['translate' => 'no', 'lang' => $code]])->all()
                : [],
            'language' => Locales::isActive((string) $user->locale) ? (string) $user->locale : Locales::DEFAULT,
        ]);
    }

    public function update(CommunicationRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $consents = $request->consents();
        $granted = collect($consents)->contains(fn (bool $on, string $column): bool => $on && ! $user->{$column});

        $user->forceFill($consents + [
            'notification_preferences' => array_merge((array) ($user->notification_preferences ?? []), $request->preferences()),
        ]);

        if ($granted) {
            $user->marketing_consented_at = now();
        }

        /* İletişim Dili: the member's language (User::useLanguage); the newsletter subscription follows it when the account is saved. */
        if ($request->language() !== null) {
            $user->locale = $request->language();
        }

        $user->save();

        /* The newsletter subscription of the same address follows the switch, else it would keep writing to someone who said no. */
        $subscriber = NewsletterSubscriber::query()->forEmail((string) $user->email)->first();

        if ($subscriber !== null && $user->marketing_email !== $subscriber->isActive()) {
            $subscriber->forceFill($user->marketing_email
                ? ['unsubscribed_at' => null, 'confirmed_at' => $subscriber->confirmed_at ?? now(), 'consented_at' => now()]
                : ['unsubscribed_at' => $subscriber->unsubscribed_at ?? now()])->save();
        }

        $status = $request->boolean('unsubscribe_all')
            ? __('Tüm kampanya iletilerinden çıktınız. Değişiklik en geç 3 iş günü içinde her kanalda geçerli olur.')
            : __('Tercihleriniz kaydedildi.');

        return redirect()->to(route('communication'), Response::HTTP_SEE_OTHER)->with('status', $status);
    }
}
