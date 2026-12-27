<?php

namespace App\Http\Middleware;

use App\Support\Currency;
use Closure;
use Illuminate\Http\Request;
use Livewire\Features\SupportDisablingBackButtonCache\SupportDisablingBackButtonCache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cache-Control by the kind of the address (routes.py kinds, decision 0058):
 * public pages "public, max-age=0" with an ETag (the service worker may keep
 * them for offline use); personal pages and flow steps "private, no-store"
 * (never stored by the browser or the worker); a public page drawn with
 * another display currency "private, max-age=0". The route's kind is set with
 * ->kind('public' | 'private'); unmarked storefront routes are private.
 */
class PageCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $kind = $request->route()?->getAction('kind') ?? 'private';

        if ($response->headers->has('X-Page-Kind')) {
            $kind = $response->headers->get('X-Page-Kind');
            $response->headers->remove('X-Page-Kind');
        }

        /* A page that shows a one-time message or form errors is personal for this request. */
        $hasFlash = $request->hasSession()
            && $request->session()->hasAny(['status', 'warning', 'errors', '_old_input']);

        $isPublic = in_array($kind, ['public', 'data'], true)
            && ! $hasFlash
            && $request->isMethodCacheable()
            && $response->getStatusCode() === 200
            && ! $request->getQueryString();

        if ($isPublic) {
            /*
             * The cart drawer (Livewire) is on every page; Livewire would mark
             * the page no-store for the back button. Public pages keep their
             * revalidated cache: the ETag changes with the cart's contents.
             */
            SupportDisablingBackButtonCache::$disableBackButtonCache = false;

            /* data: JSON the scripts read (address lists, search index): an hour, then revalidated. */
            $response->headers->set('Cache-Control', $kind === 'data' ? 'public, max-age=3600' : 'public, max-age=0');

            /*
             * A page that carries approximate prices in the visitor's own
             * currency (decision 0065) is theirs: the browser and the worker
             * may keep it and revalidate, a shared cache may not, so another
             * visitor never receives it. Data files are in lira for everyone.
             */
            if ($kind !== 'data' && Currency::display() !== null) {
                $response->headers->set('Cache-Control', 'private, max-age=0');
                $response->setVary('Cookie', false);
            }

            if (method_exists($response, 'getContent') && ($content = $response->getContent()) !== false) {
                $response->setEtag(hash('xxh128', $content));
                $response->isNotModified($request);
            }

            return $response;
        }

        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
