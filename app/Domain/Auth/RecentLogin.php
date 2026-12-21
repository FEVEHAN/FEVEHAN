<?php

namespace App\Domain\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * Re-authentication (analytics.html › Yeniden Doğrulama): changing the
 * e-mail or the phone and adding a passkey ask for the password again when
 * the customer did not sign in (or confirm) in the last 5 minutes. The
 * password change and the account deletion always ask for it. A customer
 * without a password (code or passkey only) is not asked for one.
 */
final class RecentLogin
{
    public const MINUTES = 5;

    private const KEY = 'recent_login_at';

    private const HELD = 'recent_login_held';

    private const INTENDED = 'recent_login_intended';

    public static function stamp(Request $request): void
    {
        if ($request->hasSession()) {
            $request->session()->put(self::KEY, now()->getTimestamp());
        }
    }

    public static function isFresh(Request $request, User $user): bool
    {
        if (! $user->hasPassword()) {
            return true;
        }

        $at = $request->hasSession() ? (int) $request->session()->get(self::KEY, 0) : 0;

        return $at >= now()->subMinutes(self::MINUTES)->getTimestamp();
    }

    /** @param  array<string, mixed>  $input  What the customer typed, given back after the password. */
    public static function hold(Request $request, array $input): void
    {
        $request->session()->put(self::HELD, $input);
    }

    /** @return array<string, mixed> */
    public static function held(Request $request): array
    {
        return (array) $request->session()->pull(self::HELD, []);
    }

    /** Where the confirmation page leads back to. */
    public static function intend(Request $request, string $url): void
    {
        $request->session()->put(self::INTENDED, $url);
    }

    public static function intended(Request $request, string $fallback): string
    {
        return (string) $request->session()->pull(self::INTENDED, $fallback);
    }
}
