<?php

namespace App\Domain\Seo;

use App\Support\Localization\Locales;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\HttpFoundation\Response;

/**
 * Renders a storefront address inside the running application, as an
 * anonymous first-time visitor sees it (no cookies, no signed-in user, an
 * empty cart): the Markdown mirror and llms.txt read the page the shop
 * really serves, so their titles, descriptions and text never drift from it.
 *
 * The page goes through the whole HTTP kernel (middleware, route, view,
 * PageCache's Cache-Control). Its session is a fresh in-memory one, so no
 * session row is written and nothing of the caller's session (a signed-in
 * user, a cart) reaches the page; afterwards the caller's request, session,
 * guards, language and route alternates are put back.
 */
final class PageRenderer
{
    public function __construct(private readonly Application $app) {}

    /**
     * @param  string  $path  "/amber-ve-sedir/", "/en/about/"
     */
    public function render(string $path): Response
    {
        $outer = $this->app->bound('request') ? $this->app->make('request') : null;

        $inner = Request::create($this->root().$path, 'GET', server: [
            'HTTP_ACCEPT' => 'text/html,application/xhtml+xml',
            'HTTP_USER_AGENT' => 'PageRenderer',
        ]);

        $state = $this->isolate();

        try {
            return $this->app->make(HttpKernel::class)->handle($inner);
        } finally {
            $this->restore($state, $outer);
        }
    }

    /**
     * Scheme and host the pages are rendered under (the caller's; in the
     * console, config('app.url')): their links start with it.
     */
    public function root(): string
    {
        $request = $this->app->bound('request') ? $this->app->make('request') : null;

        return $request instanceof Request && $request->getHost() !== ''
            ? $request->getSchemeAndHttpHost()
            : rtrim((string) config('app.url'), '/');
    }

    /**
     * A fresh session manager (array driver) and fresh guards for the inner
     * request; returns what restore() puts back.
     *
     * @return array{manager: mixed, start: mixed, store: mixed, driver: mixed, locale: string}
     */
    private function isolate(): array
    {
        $state = [
            'manager' => $this->app->make('session'),
            'start' => $this->app->resolved(StartSession::class) ? $this->app->make(StartSession::class) : null,
            'store' => $this->app->resolved('session.store') ? $this->app->make('session.store') : null,
            'driver' => config('session.driver'),
            'locale' => $this->app->getLocale(),
        ];

        config(['session.driver' => 'array']);
        $this->app->instance('session', new SessionManager($this->app));
        $this->app->forgetInstance(StartSession::class);
        $this->app->forgetInstance('session.store');
        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        Locales::reset();

        return $state;
    }

    /**
     * @param  array{manager: mixed, start: mixed, store: mixed, driver: mixed, locale: string}  $state
     */
    private function restore(array $state, mixed $outer): void
    {
        config(['session.driver' => $state['driver']]);
        $this->app->instance('session', $state['manager']);

        $state['start'] !== null
            ? $this->app->instance(StartSession::class, $state['start'])
            : $this->app->forgetInstance(StartSession::class);

        $state['store'] !== null
            ? $this->app->instance('session.store', $state['store'])
            : $this->app->forgetInstance('session.store');

        $this->app->forgetScopedInstances();
        Auth::forgetGuards();
        Locales::reset();

        $this->app->setLocale($state['locale']);
        Carbon::setLocale($state['locale']);
        CarbonImmutable::setLocale($state['locale']);

        if ($outer instanceof Request) {
            $this->app->instance('request', $outer);
            Facade::clearResolvedInstance('request');
        }
    }
}
