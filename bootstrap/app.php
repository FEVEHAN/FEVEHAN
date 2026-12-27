<?php

use App\Domain\Auth\ExpiredLink;
use App\Http\Middleware\EnsureTrailingSlash;
use App\Http\Middleware\MarkdownMirror;
use App\Http\Middleware\PageCache;
use App\Http\Middleware\PrelaunchLock;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\TidyHtml;
use App\Support\Localization\Locales;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Middleware\FrameGuard;
use Illuminate\Http\Request;
use Illuminate\Routing\Exceptions\InvalidSignatureException;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth']])
    ->withEvents(discover: [
        __DIR__.'/../app/Listeners',
        __DIR__.'/../app/Domain/*/Listeners',
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        /* Markdown mirrors: any public page + index.md (docs/20-architecture/20-seo-geo.md). */
        $middleware->append(MarkdownMirror::class);

        /* No other site may show our pages in a frame (clickjacking), the panel included: the CSP is report-only until it is enforced and the panel has none. */
        $middleware->append(FrameGuard::class);

        $middleware->alias([
            'locale' => SetLocale::class,
        ]);

        /* Storefront routes (both languages): canonical address, headers, cache by kind. */
        $middleware->group('storefront', [
            EnsureTrailingSlash::class,
            SecurityHeaders::class,
            PageCache::class,
            TidyHtml::class,
            PrelaunchLock::class,
        ]);

        /* The page's language is set before route model binding: slugs are looked up in that language. */
        $middleware->prependToPriorityList(
            before: SubstituteBindings::class,
            prepend: SetLocale::class,
        );

        $middleware->redirectGuestsTo(fn (Request $request) => route(Locales::namePrefix(Locales::ofPath($request->path())).'login'));
        $middleware->redirectUsersTo(fn (Request $request) => route('account'));

        /* The payment providers post back to these without our CSRF token; their signature is checked instead. */
        $middleware->preventRequestForgery(except: [
            'odeme/3d-secure/donus/*',
            '*/checkout/3d-secure/return/*',   // the other languages: /en/, /de/ …
            'webhooks/*',
            /* One-click unsubscribe from mail clients (RFC 8058, List-Unsubscribe-Post); the link is signed. */
            'e-posta-tercihleri*',
            '*/email-preferences*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        /* An address typed with capitals matches no route, so EnsureTrailingSlash (route middleware) never sees it. */
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            $path = $request->getPathInfo();

            if (! $request->isMethod('GET') || preg_match('/[A-Z]/', $path) !== 1 || str_contains(Str::afterLast($path, '/'), '.') || $request->is('admin*', 'livewire*')) {
                return null;
            }

            $query = $request->getQueryString();

            return redirect()->to($request->getSchemeAndHttpHost().$request->getBaseUrl().rtrim(mb_strtolower($path), '/').'/'.($query ? '?'.$query : ''), 301);
        });

        /* An expired or altered signed link (verification, reset, activation): the link-expired page. */
        $exceptions->render(fn (InvalidSignatureException $e, Request $request) => ExpiredLink::response($request));

        /* The sign-in redirect for a guest is made here, outside the middleware: it is never stored either. */
        $exceptions->respond(function (Response $response, Throwable $e, Request $request): Response {
            if ($e instanceof AuthenticationException && $response->isRedirection()) {
                $response->headers->set('Cache-Control', 'private, no-store');
            }

            /* The framework writes its own sentences in English ("Too Many Attempts.", "Unauthenticated."); lang/tr.json holds their Turkish. */
            if ($response instanceof JsonResponse && is_array($data = $response->getData(true)) && is_string($data['message'] ?? null) && Lang::hasForLocale($data['message'])) {
                $response->setData([...$data, 'message' => __($data['message'])]);
            }

            return $response;
        });
    })->create();
