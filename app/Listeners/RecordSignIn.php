<?php

namespace App\Listeners;

use App\Domain\Auth\SignInRecorder;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Every sign-in is written to the history and its device recognised
 * (a new device sends NewDeviceLogin); a wrong password for an existing
 * account is written as a blocked attempt (App\Domain\Auth\SignInRecorder).
 *
 * The member's language follows the sign-in: a customer who signs in on a
 * page of another language than the one the account keeps (users.locale)
 * gets that language from then on; the e-mails, SMS and notifications of
 * the account follow it (40-urls-and-i18n.md: "E-postalar alıcının diliyle
 * gönderilir"). Every way in counts alike, since each ends in the guard's
 * Login event: password, e-mailed code, two-step verification, passkey,
 * the activation, verification and password-reset links, the password set
 * on the order confirmation, registration. What does not count:
 *  - a "remember me" return visit (the guard signs the member back in on
 *    whatever page they open: that is a visit, not a choice);
 *  - the panel's sign-in and any other request outside the storefront;
 *  - staff accounts (for them the column is the panel's language);
 *  - a language that is off.
 * Opening a page in another language while signed in changes nothing
 * either: the address decides the page, the account decides the messages.
 */
class RecordSignIn
{
    public function __construct(private SignInRecorder $recorder, private Request $request) {}

    public function handleLogin(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->recorder->succeeded($event->user, $this->request, $event->remember);

            if ($this->chosen($event)) {
                $event->user->useLanguage(app()->getLocale());
                $this->returnInLanguage(app()->getLocale());
            }
        }
    }

    public function handleFailed(Failed $event): void
    {
        if ($event->user instanceof User) {
            $this->recorder->failed($event->user, $this->request);
        }
    }

    /** A sign-in the member made themselves on a storefront page (not the guard's "remember me" return). */
    private function chosen(Login $event): bool
    {
        if (! $this->request->route()?->getAction('storefront')) {
            return false;
        }

        $guard = Auth::guard($event->guard);

        return ! ($guard instanceof StatefulGuard && $guard->viaRemember());
    }

    /**
     * The address the member was on their way to (url.intended) is opened
     * in the language they signed in with: /hesabim/siparislerim/ asked,
     * language changed on the sign-in page, /en/account/orders/ opened.
     * An address that has no counterpart is left as it is.
     */
    private function returnInLanguage(string $locale): void
    {
        if (! $this->request->hasSession() || ! Locales::isActive($locale)) {
            return;
        }

        $intended = $this->request->session()->get('url.intended');

        if (! is_string($intended) || $intended === '') {
            return;
        }

        $path = (string) parse_url($intended, PHP_URL_PATH);
        $host = parse_url($intended, PHP_URL_HOST);

        if (Locales::ofPath($path) === $locale || ($host !== null && $host !== $this->request->getHost())) {
            return;
        }

        try {
            $route = Route::getRoutes()->match(Request::create($intended));
            $name = (string) $route->getName();

            if ($name === '' || ! $route->getAction('storefront')) {
                return;
            }

            $parameters = array_intersect_key($route->parameters(), array_flip($route->parameterNames()));
            $query = (string) parse_url($intended, PHP_URL_QUERY);
            $url = Locales::in($locale, fn (): string => route(Locales::plainRouteName($name), $parameters));

            $this->request->session()->put('url.intended', $query === '' ? $url : $url.'?'.$query);
        } catch (Throwable) {
            return;
        }
    }
}
