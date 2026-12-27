<?php

namespace App\Domain\Auth;

use App\Models\DataExport;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

/**
 * The links the account e-mails carry (75-emails.md › Hesap), each in the
 * recipient's language, absolute and time-limited (the link-expired page
 * lists the same limits): password reset 60 minutes (the password broker's
 * token, kept hashed), e-mail verification 24 hours and account
 * activation 7 days (signed; the activation link stops working once a
 * password is set), the KVKK data copy 7 days (signed, only for its
 * owner, signed in). The mailables build their links here.
 */
final class AuthLinks
{
    public const VERIFY_HOURS = 24;

    public const ACTIVATE_DAYS = 7;

    /** Links of any kind sent to one address in a day (decision 0106). */
    public const DAILY_LIMIT = 3;

    /**
     * Counts a link for the address; false once the day's limit is
     * reached (the page answers the same, the link is not sent).
     */
    public static function allowSend(string $email): bool
    {
        $key = 'auth-links:'.sha1(mb_strtolower(trim($email)));

        if (RateLimiter::tooManyAttempts($key, self::DAILY_LIMIT)) {
            return false;
        }

        RateLimiter::hit($key, 60 * 60 * 24);

        return true;
    }

    /** Minutes a password reset link works (config auth.passwords.users.expire). */
    public static function resetMinutes(): int
    {
        return (int) config('auth.passwords.users.expire', 60);
    }

    /** /e-posta-dogrula/?t=…&expires=…&signature=… (verify-email). */
    public static function verifyEmail(User $user): string
    {
        return self::in($user, fn (): string => URL::temporarySignedRoute(
            'email-verified', now()->addHours(self::VERIFY_HOURS), ['t' => $user->getKey().'.'.self::emailHash($user)],
        ));
    }

    /** /sifre-yenile/?t=…&email=… (password-reset); the token comes from the password broker. */
    public static function resetPassword(User $user, string $token): string
    {
        return self::in($user, fn (): string => route('reset-password', ['t' => $token, 'email' => $user->email]));
    }

    /** /hesap-etkinlestir/?t=…&expires=…&signature=… (activate-account): seven days, once. */
    public static function activateAccount(User $user): string
    {
        return self::in($user, fn (): string => URL::temporarySignedRoute(
            'activate-account', now()->addDays(self::ACTIVATE_DAYS), ['t' => $user->getKey().'.'.self::activationHash($user)],
        ));
    }

    /** /hesabim/veri-kopyasi/?t=…&expires=…&signature=… (data-export-ready). */
    public static function dataExport(DataExport $export): string
    {
        $user = User::query()->whereKey($export->user_id)->first();

        return self::in($user, fn (): string => URL::temporarySignedRoute(
            'data-export', $export->expires_at ?? now()->addDays(DataExport::DOWNLOAD_DAYS), ['t' => $export->token],
        ));
    }

    /** The account a verification link names, or null when it was changed or tampered with. */
    public static function userForVerification(Request $request): ?User
    {
        $user = self::userFromToken($request);

        return $user !== null && hash_equals(self::emailHash($user), self::tokenHash($request)) ? $user : null;
    }

    /** The account an activation link names, or null once a password is set. */
    public static function userForActivation(Request $request): ?User
    {
        $user = self::userFromToken($request);

        return $user !== null && ! $user->is_admin && ! $user->hasPassword() && hash_equals(self::activationHash($user), self::tokenHash($request)) ? $user : null;
    }

    private static function userFromToken(Request $request): ?User
    {
        $token = (string) $request->query('t', '');

        if (preg_match('/^(\d+)\.[a-f0-9]{40}$/', $token, $match) !== 1) {
            return null;
        }

        return User::query()->whereKey((int) $match[1])->first();
    }

    private static function tokenHash(Request $request): string
    {
        return (string) substr((string) strstr((string) $request->query('t', ''), '.'), 1);
    }

    private static function emailHash(User $user): string
    {
        return sha1(mb_strtolower((string) $user->email));
    }

    /** Changes once a password is set or the address changes: the link works once. */
    private static function activationHash(User $user): string
    {
        return sha1(mb_strtolower((string) $user->email).'|'.(string) $user->getAuthPassword());
    }

    /**
     * @param  callable(): string  $build
     */
    private static function in(?User $user, callable $build): string
    {
        $locale = in_array($user?->locale, Locales::all(), true) ? $user->locale : app()->getLocale();

        return Locales::in($locale, $build);
    }
}
