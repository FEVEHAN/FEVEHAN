<?php

namespace App\Http\Middleware;

use App\Support\Localization\Locales;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The password-protected store before launch (decisions 0085, 0135): while
 * `shop.prelaunch.enabled` is on, every storefront address answers with the
 * coming-soon page (pages.system.coming-soon, no-store, noindex). The invite
 * password, posted to the same address, opens the store for the session;
 * admins pass. The sign-up (newsletter, double opt-in) and the privacy
 * notice it links to stay reachable.
 */
class PrelaunchLock
{
    /** Routes the coming-soon page itself needs. */
    private const OPEN = ['newsletter.store', 'newsletter-confirm', 'unsubscribe', 'unsubscribe.update', 'privacy', 'kvkk', 'cookie-policy', 'cookie-preferences', 'privacy-policy', 'marketing-consent', 'offline'];

    public const SESSION_KEY = 'prelaunch_access';

    public function handle(Request $request, Closure $next): Response
    {
        if (! config('shop.prelaunch.enabled') || $this->isOpen($request)) {
            return $next($request);
        }

        if ($request->isMethod('post') && $request->has('password') && ! $request->has('email')) {
            $password = (string) config('shop.prelaunch.password');

            if ($password !== '' && hash_equals($password, (string) $request->input('password'))) {
                $request->session()->put(self::SESSION_KEY, true);

                return redirect()->to($request->url())->setStatusCode(303);
            }

            return back(303)
                ->withErrors(['password' => __('Şifre doğru değil.')])
                ->withInput($request->except('password'));
        }

        $response = response()->view('pages.system.coming-soon', [], 200);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('X-Page-Kind', 'private');

        return $response;
    }

    private function isOpen(Request $request): bool
    {
        if ($request->session()->get(self::SESSION_KEY) === true || $request->user()?->is_admin) {
            return true;
        }

        $name = Locales::plainRouteName((string) $request->route()?->getName());

        return in_array($name, self::OPEN, true);
    }
}
