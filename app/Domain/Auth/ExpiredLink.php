<?php

namespace App\Domain\Auth;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * An e-mail link that no longer works: expired, used once already, or
 * altered (pages_account.link_expired). The page offers a fresh link
 * instead of an error. Rendered by the auth controllers for a spent token
 * and by the exception handler for a signed route whose signature fails
 * (Illuminate\Routing\Exceptions\InvalidSignatureException).
 */
final class ExpiredLink
{
    public static function response(?Request $request = null, ?string $email = null): Response
    {
        return response()->view('pages.auth.link-expired', ['email' => $email], Response::HTTP_FORBIDDEN);
    }
}
