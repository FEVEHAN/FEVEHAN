<?php

namespace App\Domain\Auth;

use App\Models\LoginActivity;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The customer's open sessions (Güvenlik › Oturum Açık Cihazlar): read
 * from the database session store, newest first, this device first; each
 * named by its browser and the place of the sign-in that opened it. A
 * session is never named by its id on the page, only by a keyed hash of
 * it. Signing a device out deletes its session and renews the "remember
 * me" token, so no remembered browser comes back by itself; the device in
 * hand keeps its own cookie.
 */
final class AccountSessions
{
    /**
     * @return Collection<int, array{key: string, name: ?string, location: ?string, active_at: Carbon, current: bool}>
     */
    public function list(User $user, Request $request): Collection
    {
        $currentId = $request->hasSession() ? $request->session()->getId() : '';
        $rows = $this->usesDatabase()
            ? $this->table()->where('user_id', $user->getKey())->orderByDesc('last_activity')->get(['id', 'user_agent', 'last_activity'])
            : collect();

        $sessions = $rows->map(fn (object $row): array => [
            'id' => (string) $row->id,
            'agent' => $row->user_agent,
            'active_at' => Carbon::createFromTimestamp((int) $row->last_activity),
        ]);

        if (! $sessions->contains('id', $currentId)) {
            $sessions->prepend(['id' => $currentId, 'agent' => $request->userAgent(), 'active_at' => now()]);
        }

        $places = LoginActivity::query()
            ->where('user_id', $user->getKey())
            ->whereIn('session_id', $sessions->pluck('id')->filter()->all())
            ->where('succeeded', true)
            ->latest('id')
            ->get(['session_id', 'location'])
            ->unique('session_id')
            ->pluck('location', 'session_id');

        return $sessions
            ->map(fn (array $session): array => [
                'key' => $this->key($session['id']),
                'name' => DeviceName::fromUserAgent($session['agent']),
                'location' => VisitorLocation::label($places[$session['id']] ?? null),
                'active_at' => $session['id'] === $currentId ? now() : $session['active_at'],
                'current' => $session['id'] === $currentId,
            ])
            ->sortByDesc('current')
            ->values();
    }

    /** Signs one other device out; false when the key names no session of the customer's. */
    public function endOne(User $user, Request $request, string $key): bool
    {
        if (! $this->usesDatabase() || $key === '') {
            return false;
        }

        $currentId = $request->session()->getId();
        $id = $this->table()
            ->where('user_id', $user->getKey())
            ->pluck('id')
            ->first(fn (string $id): bool => $id !== $currentId && hash_equals($this->key($id), $key));

        if ($id === null) {
            return false;
        }

        $this->table()->where('id', $id)->delete();
        $this->renewRememberToken($user, $request);

        return true;
    }

    /** Signs every other device out; this one stays signed in. */
    public function endOthers(User $user, Request $request): void
    {
        if ($this->usesDatabase()) {
            $this->table()
                ->where('user_id', $user->getKey())
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        $this->renewRememberToken($user, $request);
    }

    /** Signs every device out (account closed or erased). */
    public function endAll(User $user): void
    {
        if ($this->usesDatabase()) {
            $this->table()->where('user_id', $user->getKey())->delete();
        }

        if ($user->exists) {
            $user->setRememberToken(Str::random(60));
            $user->saveQuietly();
        }
    }

    /**
     * After a password change: this session keeps working (the guard's
     * password hash in the session follows the new password).
     */
    public function keepCurrent(User $user, Request $request): void
    {
        $guard = Auth::guard();

        if ($guard instanceof SessionGuard && $request->hasSession() && $user->hasPassword()) {
            $request->session()->put('password_hash_'.$guard->getName(), $guard->hashPasswordForCookie((string) $user->getAuthPassword()));
        }
    }

    /** The keyed hash that names a session on the page. */
    public function key(string $sessionId): string
    {
        return substr(hash_hmac('sha256', $sessionId, (string) config('app.key')), 0, 32);
    }

    private function renewRememberToken(User $user, Request $request): void
    {
        $guard = Auth::guard();
        $user->setRememberToken(Str::random(60));
        $user->saveQuietly();

        if ($guard instanceof SessionGuard && $request->cookies->has($guard->getRecallerName())) {
            Cookie::queue(Cookie::make(
                $guard->getRecallerName(),
                $user->getAuthIdentifier().'|'.$user->getRememberToken().'|'.$guard->hashPasswordForCookie((string) $user->getAuthPassword()),
                576000,
            ));
        }
    }

    private function usesDatabase(): bool
    {
        return config('session.driver') === 'database';
    }

    private function table(): Builder
    {
        return DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'));
    }
}
