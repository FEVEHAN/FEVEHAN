<?php

namespace App\Domain\Content;

use App\Models\HelpfulVote;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Keeps one “Bu sayfa işinize yaradı mı?” answer (<x-helpful>) per visitor
 * and page: the visitor is the signed-in customer, else a random token kept
 * in the session (it survives the session id changing at sign-in); only a
 * hash of it is stored, no personal data. A second answer from the same
 * visitor on the same page is not counted. Used by every content page that
 * shows the question (articles, FAQ, shipping and returns).
 */
final class RecordHelpfulVote
{
    /** The session key of the visitor token. */
    private const TOKEN = 'helpful_visitor';

    /**
     * @param  string  $page  The page name (faq, shipping-returns, care-hub) or "blog-post:<id>".
     */
    public function __invoke(string $page, bool $helpful, Request $request): void
    {
        HelpfulVote::query()->insertOrIgnore([
            'page' => $page,
            'locale' => app()->getLocale(),
            'is_helpful' => $helpful,
            'voter' => hash('sha256', $this->visitor($request).'|'.config('app.key')),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function visitor(Request $request): string
    {
        if ($request->user() !== null) {
            return 'user:'.$request->user()->getAuthIdentifier();
        }

        $session = $request->session();

        if (! is_string($session->get(self::TOKEN))) {
            $session->put(self::TOKEN, Str::random(40));
        }

        return 'session:'.$session->get(self::TOKEN);
    }
}
