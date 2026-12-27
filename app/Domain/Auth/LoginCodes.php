<?php

namespace App\Domain\Auth;

use App\Events\LoginCodeRequested;
use App\Models\LoginCode;
use App\Models\User;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Sign in with a one-time code (pages_account.verify_code): six digits,
 * ten minutes, only the hash is kept, five wrong tries and it lapses. The
 * e-mail goes through LoginCodeRequested (login-code). Whether the
 * address has an account is never told: the page says the same either
 * way and a code goes out only to a customer's account: six digits from an
 * inbox never open the panel (decision 0190). The address waiting for
 * its code and when it was sent stay in the session (the resend
 * countdown starts from the server's time).
 */
final class LoginCodes
{
    public const LENGTH = 6;

    public const LIFETIME_MINUTES = 10;

    /** Seconds before another code may be asked for (the resend limiter allows one a minute). */
    public const RESEND_SECONDS = 60;

    public const SESSION = 'auth.login_code';

    public const PURPOSE = 'login';

    public function __construct(private Session $session) {}

    /** Sends a code to the address when it has an account, and remembers the address. */
    public function send(string $email, ?string $ip = null): void
    {
        $email = self::normalize($email);
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && ! $user->is_admin) {
            LoginCode::query()
                ->where('email', $email)
                ->where('purpose', self::PURPOSE)
                ->whereNull('used_at')
                ->where('expires_at', '>', now())
                ->update(['expires_at' => now()]);

            $code = self::generate();

            LoginCode::query()->create([
                'user_id' => $user->getKey(),
                'email' => $email,
                'code_hash' => Hash::make($code),
                'purpose' => self::PURPOSE,
                'ip_address' => $ip,
                'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
            ]);

            LoginCodeRequested::dispatch($email, $code, $user);
        }

        $this->session->put(self::SESSION, ['email' => $email, 'sent_at' => now()->getTimestamp()]);
    }

    /** The address waiting for its code, or null. */
    public function pendingEmail(): ?string
    {
        $pending = $this->session->get(self::SESSION);

        return is_array($pending) && is_string($pending['email'] ?? null) ? $pending['email'] : null;
    }

    /** Seconds left before another code may be asked for (0: now). */
    public function resendIn(): int
    {
        $pending = $this->session->get(self::SESSION);
        $sentAt = is_array($pending) ? (int) ($pending['sent_at'] ?? 0) : 0;

        return max(0, self::RESEND_SECONDS - (now()->getTimestamp() - $sentAt));
    }

    /**
     * Checks the code for the waiting address: the account when it is
     * right (the code is spent), otherwise the reason: "invalid" (wrong,
     * tries left) or "expired" (lapsed, spent or too many tries).
     *
     * @return User|'invalid'|'expired'
     */
    public function verify(string $code): User|string
    {
        $email = $this->pendingEmail();

        if ($email === null) {
            return 'expired';
        }

        $loginCode = LoginCode::query()
            ->usable()
            ->where('email', $email)
            ->where('purpose', self::PURPOSE)
            ->latest('id')
            ->first();

        if ($loginCode === null) {
            return 'expired';
        }

        if (! $loginCode->matches(preg_replace('/\D/', '', $code) ?? '')) {
            $loginCode->increment('attempts');

            return $loginCode->attempts >= LoginCode::MAX_ATTEMPTS ? 'expired' : 'invalid';
        }

        $loginCode->forceFill(['used_at' => now()])->save();
        $user = User::query()->whereKey($loginCode->user_id)->first() ?? User::query()->where('email', $email)->first();

        if ($user === null || $user->is_admin) {
            return 'expired';
        }

        $this->forget();

        return $user;
    }

    public function forget(): void
    {
        $this->session->forget(self::SESSION);
    }

    public static function normalize(string $email): string
    {
        return Str::lower(trim($email));
    }

    private static function generate(): string
    {
        return str_pad((string) random_int(0, (10 ** self::LENGTH) - 1), self::LENGTH, '0', STR_PAD_LEFT);
    }
}
