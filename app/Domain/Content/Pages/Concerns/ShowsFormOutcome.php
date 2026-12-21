<?php

namespace App\Domain\Content\Pages\Concerns;

use Illuminate\Http\Request;

/**
 * A page with a form: right after a post it shows that visitor's thanks or
 * their errors and answers (session flash), so that one view is personal
 * (X-Page-Kind: private, never kept by the service worker); otherwise the
 * page is the same for everyone.
 */
trait ShowsFormOutcome
{
    /** @return array{pageKind?: string} */
    protected function formOutcomeKind(Request $request): array
    {
        if (! $request->hasSession()) {
            return [];
        }

        $session = $request->session();

        return $session->has('status') || $session->has('errors') || $session->has('_old_input')
            ? ['pageKind' => 'private']
            : [];
    }
}
