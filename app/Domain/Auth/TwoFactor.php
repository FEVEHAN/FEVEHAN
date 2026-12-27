<?php

namespace App\Domain\Auth;

use App\Events\TwoFactorEnabled;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * Two-step verification of a customer (Güvenlik › İki Adımlı Doğrulama):
 * an authenticator app makes a six-digit code every thirty seconds. The
 * secret and the recovery codes live in the columns the admin panel's own
 * app authentication uses (app_authentication_secret, encrypted, and
 * app_authentication_recovery_codes, each code hashed), so an account has
 * one second step for the shop and the panel alike.
 *
 * Turning on takes two moves: start() makes a secret and keeps it in the
 * session only; confirm() saves it when the app's first code is right and
 * returns the ten recovery codes, shown once. A code works once: the same
 * code is refused for the next ninety seconds. A recovery code works once
 * and is struck from the list. The sign-in challenge keeps the customer in
 * the session as "pending" (pending()) until a code is right.
 */
final class TwoFactor
{
    public const RECOVERY_CODES = 10;

    /** Session keys: the secret waiting for its first code; the customer waiting for the second step. */
    private const SETUP = 'two_factor.setup';

    private const PENDING = 'two_factor.pending';

    public function __construct(private Google2FA $google) {}

    /** A new secret, kept in the session until confirm(). */
    public function start(Session $session): string
    {
        $secret = $this->google->generateSecretKey(32);
        $session->put(self::SETUP, $secret);

        return $secret;
    }

    public function setupSecret(Session $session): ?string
    {
        $secret = $session->get(self::SETUP);

        return is_string($secret) ? $secret : null;
    }

    public function cancel(Session $session): void
    {
        $session->forget(self::SETUP);
    }

    /** The otpauth address an authenticator app reads from the QR code. */
    public function uri(User $user, string $secret): string
    {
        return $this->google->getQRCodeUrl((string) config('shop.brand'), $user->email, $secret);
    }

    /**
     * Saves the secret when the first code is right.
     *
     * @return ?list<string> the recovery codes (shown once), or null when the code is wrong
     */
    public function confirm(User $user, Session $session, string $code): ?array
    {
        $secret = $this->setupSecret($session);

        if ($secret === null || ! $this->google->verifyKey($secret, $this->digits($code), 1)) {
            return null;
        }

        $session->forget(self::SETUP);
        $codes = $this->makeCodes();

        $user->forceFill([
            'app_authentication_secret' => $secret,
            'app_authentication_recovery_codes' => array_map(fn (string $recovery): string => Hash::make($recovery), $codes),
        ])->save();

        TwoFactorEnabled::dispatch($user);

        return $codes;
    }

    /**
     * New recovery codes in place of the old ones.
     *
     * @return list<string>
     */
    public function regenerate(User $user): array
    {
        $codes = $this->makeCodes();
        $user->forceFill(['app_authentication_recovery_codes' => array_map(fn (string $recovery): string => Hash::make($recovery), $codes)])->save();

        return $codes;
    }

    public function disable(User $user): void
    {
        $user->forceFill(['app_authentication_secret' => null, 'app_authentication_recovery_codes' => null])->save();
    }

    /** The app's code: right once, within a minute either side of now. */
    public function verifyCode(User $user, string $code): bool
    {
        $digits = $this->digits($code);
        $secret = $user->getAppAuthenticationSecret();

        if ($secret === null || strlen($digits) !== 6 || ! $this->google->verifyKey($secret, $digits, 1)) {
            return false;
        }

        return Cache::add('two-factor:'.$user->getKey().':'.$digits, true, 90);
    }

    /** A recovery code: right once; it leaves the list. */
    public function verifyRecoveryCode(User $user, string $code): bool
    {
        $code = strtoupper(trim($code));
        $codes = $user->getAppAuthenticationRecoveryCodes() ?? [];

        foreach ($codes as $index => $hash) {
            if (Hash::check($code, $hash)) {
                unset($codes[$index]);
                $user->forceFill(['app_authentication_recovery_codes' => array_values($codes)])->save();

                return true;
            }
        }

        return false;
    }

    public function recoveryCodesLeft(User $user): int
    {
        return count($user->getAppAuthenticationRecoveryCodes() ?? []);
    }

    /** The customer who passed the first step (password, e-mailed code, new password) and owes the second. */
    public function hold(Session $session, User $user, bool $remember): void
    {
        $session->put(self::PENDING, ['id' => $user->getKey(), 'remember' => $remember, 'until' => now()->addMinutes(10)->getTimestamp()]);
    }

    /** @return ?array{user: User, remember: bool} */
    public function pending(Session $session): ?array
    {
        $held = $session->get(self::PENDING);

        if (! is_array($held) || ($held['until'] ?? 0) < now()->getTimestamp()) {
            $session->forget(self::PENDING);

            return null;
        }

        $user = User::query()->find($held['id']);

        return $user instanceof User && $user->hasTwoFactor() ? ['user' => $user, 'remember' => (bool) $held['remember']] : null;
    }

    public function release(Session $session): void
    {
        $session->forget(self::PENDING);
    }

    /** @return list<string> */
    private function makeCodes(): array
    {
        return collect(range(1, self::RECOVERY_CODES))
            ->map(fn (): string => strtoupper(Str::random(5).'-'.Str::random(5)))
            ->all();
    }

    private function digits(string $code): string
    {
        return preg_replace('/\D+/', '', $code) ?? '';
    }
}
