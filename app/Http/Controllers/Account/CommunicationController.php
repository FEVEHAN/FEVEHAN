<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CommunicationRequest;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * İletişim Tercihlerim (pages_account.communication): the commercial
 * message consents per channel, recorded with their date (the İYS record
 * is written from users.marketing_* and marketing_consented_at), and the
 * personal reminders with their channel (notification_preferences).
 * Order and security messages are not a matter of consent.
 */
class CommunicationController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();
        $preferences = (array) ($user->notification_preferences ?? []);

        return view('pages.account.communication', [
            'user' => $user,
            'notify' => collect(CommunicationRequest::REMINDERS)
                ->mapWithKeys(fn (string $key): array => [$key => (bool) ($preferences[$key] ?? false)])
                ->all(),
            'channel' => in_array($preferences['channel'] ?? null, CommunicationRequest::CHANNELS, true) ? $preferences['channel'] : 'email',
            'consented' => (bool) ($user->marketing_email || $user->marketing_sms || $user->marketing_phone),
        ]);
    }

    public function update(CommunicationRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $consents = $request->consents();
        $granted = collect($consents)->contains(fn (bool $on, string $column): bool => $on && ! $user->{$column});

        $user->forceFill($consents + [
            'notification_preferences' => array_merge((array) ($user->notification_preferences ?? []), $request->reminders()),
        ]);

        if ($granted) {
            $user->marketing_consented_at = now();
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
