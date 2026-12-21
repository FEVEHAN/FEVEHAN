<?php

namespace App\Http\Controllers\Content\Concerns;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A public page that shows this visitor's own state is not stored by the
 * browser or the service worker: X-Page-Kind: private (PageCache) when the
 * session flashes form errors, a status, old input or a “helpful” thanks,
 * or when the page says so itself.
 */
trait MarksPrivatePages
{
    /** Session keys that make the page this visitor's own. */
    private const PERSONAL_SESSION_KEYS = ['errors', 'status', '_old_input', 'helpful', 'contact_number'];

    protected function markPrivate(Request $request, Response $response, bool $private = false): Response
    {
        if ($private || ($request->hasSession() && $request->session()->hasAny(self::PERSONAL_SESSION_KEYS))) {
            $response->headers->set('X-Page-Kind', 'private');
        }

        return $response;
    }
}
