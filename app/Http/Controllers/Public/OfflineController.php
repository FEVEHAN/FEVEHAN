<?php

namespace App\Http\Controllers\Public;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The installed app's offline page (/cevrimdisi/, /en/offline/): the
 * service worker precaches it and answers every page it cannot reach with
 * it. Never indexed (the route is private: noindex, nofollow).
 */
class OfflineController
{
    public function __invoke(Request $request): Response
    {
        return response()->view('pages.system.offline');
    }
}
