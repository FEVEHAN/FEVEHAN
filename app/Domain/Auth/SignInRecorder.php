<?php

namespace App\Domain\Auth;

use App\Domain\Analytics\Ga4;
use App\Events\NewDeviceLogin;
use App\Models\LoginActivity;
use App\Models\User;
use App\Models\UserDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * What a sign-in leaves behind (App\Listeners\RecordSignIn): a line in the
 * sign-in history (Güvenlik › Son Girişler, 90 days), the device it came
 * from (a long-lived cookie holds a random token, only its hash is kept)
 * and, when the device is new to an account that has signed in before,
 * the new-device e-mail (NewDeviceLogin). A refused password is written
 * as a blocked attempt. Signing in also cancels a pending deletion.
 *
 * The controller names the way in before it signs the customer in
 * (method(): password, code, register, reset, activation, verification);
 * a "remember me" sign-in is "remember".
 */
final class SignInRecorder
{
    public const DEVICE_COOKIE = 'device';

    /** One year (cookie policy): the device stays known while the cookie lives. */
    public const DEVICE_COOKIE_MINUTES = 60 * 24 * 365;

    /** Request attribute holding the way in. */
    public const METHOD = 'auth.method';

    public function __construct(private AccountDeletion $deletion) {}

    /** Names the way in for the sign-in that follows in this request. */
    public static function method(string $method): void
    {
        request()->attributes->set(self::METHOD, $method);
    }

    public function succeeded(User $user, Request $request, bool $remembered = false): void
    {
        $device = DeviceName::fromUserAgent($request->userAgent());
        $location = VisitorLocation::fromRequest($request);
        $method = (string) $request->attributes->get(self::METHOD, $remembered ? 'remember' : 'password');

        LoginActivity::query()->create([
            'user_id' => $user->getKey(),
            'session_id' => $request->hasSession() ? $request->session()->getId() : null,
            'method' => Str::limit($method, 20, ''),
            'succeeded' => true,
            'device' => $device,
            'ip_address' => $request->ip(),
            'location' => $location,
            'created_at' => now(),
        ]);

        $this->recognize($user, $request, $device, $location);
        $this->reportToAnalytics($method);
        RecentLogin::stamp($request);

        $user->forceFill(['last_login_at' => now()])->saveQuietly();

        if ($user->isClosing()) {
            $this->deletion->cancel($user);

            if ($request->hasSession()) {
                $request->session()->flash('status', __('Hesap silme isteğiniz iptal edildi; hesabınız yeniden açık.'));
            }
        }
    }

    /**
     * sign_up and login for GA4 (analytics.html: method password, passkey or
     * code). The event rides on the next page; no name, e-mail or id.
     */
    private function reportToAnalytics(string $method): void
    {
        if ($method === 'register') {
            Ga4::flash('sign_up', ['method' => 'password']);

            return;
        }

        $mapped = match ($method) {
            'password', 'remember', 'recovery', 'reset' => 'password',
            'passkey' => 'passkey',
            'code' => 'code',
            default => null,
        };

        if ($mapped !== null && $method !== 'remember') {
            Ga4::flash('login', ['method' => $mapped]);
        }
    }

    /** A wrong password for an existing account: written as a blocked attempt. */
    public function failed(User $user, Request $request): void
    {
        LoginActivity::query()->create([
            'user_id' => $user->getKey(),
            'session_id' => null,
            'method' => 'password',
            'succeeded' => false,
            'device' => DeviceName::fromUserAgent($request->userAgent()),
            'ip_address' => $request->ip(),
            'location' => VisitorLocation::fromRequest($request),
            'created_at' => now(),
        ]);
    }

    /** Drops sign-in lines older than the retention. */
    public static function prune(): int
    {
        return LoginActivity::query()->where('created_at', '<', now()->subDays(LoginActivity::RETENTION_DAYS))->delete();
    }

    private function recognize(User $user, Request $request, ?string $device, ?string $location): void
    {
        $token = $request->cookie(self::DEVICE_COOKIE);
        $token = is_string($token) && preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1 ? $token : null;
        $known = $token !== null
            ? $user->devices()->where('token_hash', hash('sha256', $token))->first()
            : null;

        if ($known instanceof UserDevice) {
            $known->forceFill([
                'name' => $device ?? $known->name,
                'ip_address' => $request->ip(),
                'location' => $location ?? $known->location,
                'last_login_at' => now(),
            ])->save();

            return;
        }

        $firstDevice = ! $user->devices()->exists();
        $token ??= Str::random(40);

        $user->devices()->create([
            'token_hash' => hash('sha256', $token),
            'name' => $device,
            'ip_address' => $request->ip(),
            'location' => $location,
            'last_login_at' => now(),
        ]);

        Cookie::queue(Cookie::make(self::DEVICE_COOKIE, $token, self::DEVICE_COOKIE_MINUTES, null, null, null, true, false, 'lax'));

        if (! $firstDevice) {
            NewDeviceLogin::dispatch($user, $device ?? __('Bilinmeyen cihaz'), (string) $request->ip());
        }
    }
}
