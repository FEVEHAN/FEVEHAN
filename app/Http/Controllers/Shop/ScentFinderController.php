<?php

namespace App\Http\Controllers\Shop;

use App\Domain\ScentFinder\ScentFinder;
use App\View\Storefront;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The scent finder (/koku-bulucu/, public) and its result
 * (/koku-bulucu/sonuc/?room=…&time=…&family=…&strength=…&type=…, private).
 * The answers live in the address, so a result opens again and can be
 * shared; a signed-in customer's answers are also added to the scent
 * profile. An unfinished result goes back to the first open question,
 * the answers given kept.
 */
class ScentFinderController
{
    public function show(Request $request, ScentFinder $finder): View
    {
        if (! $finder->isReady()) {
            return view('pages.shop.scent-finder-empty');
        }

        return view('pages.shop.scent-finder', [
            'answers' => $finder->answers($request->query())->query(),
            'sample' => $finder->sample(),
            'testimonials' => $finder->testimonials(),
        ]);
    }

    public function result(Request $request, ScentFinder $finder, Storefront $storefront): View|RedirectResponse
    {
        $answers = $finder->answers($request->query());
        $result = $finder->result($answers);

        if ($result === null) {
            return redirect()->to(route('scent-finder', $answers->query()).'#step-'.($answers->firstMissingStep() ?? 1));
        }

        $user = $request->user();

        if ($user !== null) {
            $finder->remember($user, $answers);
        } else {
            /* “Sonucunuzu Saklayın”: signing in comes back here, and the answers are kept. */
            $request->session()->put('url.intended', route('scent-finder-result', $answers->query()));
        }

        return view('pages.shop.scent-finder-result', [
            'result' => $result,
            'summary' => $finder->summary($result),
            'discoverySet' => $storefront->discoverySet(),
            'familyUrl' => $storefront->familyUrl($result->family),
            'saved' => $user !== null,
        ]);
    }
}
