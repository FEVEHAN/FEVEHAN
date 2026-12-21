<?php

namespace App\Console\Commands\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Mail\PointsExpiring;
use App\Models\NotificationLog;
use App\Models\PointEntry;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Puan Süresi Doluyor (50-loyalty.md § 8: loyalty:notify-expiring, daily
 * at 10:00): available points that lapse within expiry_notice_days, one
 * e-mail per member, each earning announced once. The log row remembers
 * the last expiry date a notice covered (meta.until); a later notice only
 * counts earnings past it.
 */
#[Signature('loyalty:notify-expiring')]
#[Description('E-mail members whose available points expire within 30 days (each earning once)')]
class SendPointsExpiringNotices extends Command
{
    public function handle(AutomationSettings $settings, Notifier $notifier): int
    {
        if (! $settings->enabled('loyalty', 'points_expiring')) {
            $this->components->info('Points-expiring notices are switched off.');

            return self::SUCCESS;
        }

        $days = $settings->integer('loyalty', 'expiry_notice_days', (int) config('loyalty.expiry_notice_days', 30));
        $sent = 0;

        PointEntry::query()
            ->expiringWithin($days)
            ->where('expires_at', '>', now())
            ->orderBy('user_id')
            ->get(['id', 'user_id', 'remaining', 'expires_at'])
            ->groupBy('user_id')
            ->each(function (Collection $entries, int|string $userId) use ($notifier, &$sent): void {
                $covered = $this->coveredUntil((int) $userId);
                $new = $entries->filter(fn (PointEntry $entry): bool => $covered === null || $entry->expires_at->greaterThan($covered));
                $user = User::query()->find($userId);

                if ($new->isEmpty() || $user === null) {
                    return;
                }

                $until = $new->max('expires_at');

                $log = $notifier->send(
                    'points-expiring',
                    $user->email,
                    new PointsExpiring($user, (int) $new->sum('remaining'), $new->min('expires_at')),
                    $user,
                    'points-expiring:'.$user->id.':'.$until->format('Y-m-d'),
                );

                $log?->update(['meta' => array_merge($log->meta ?? [], ['until' => $until->toIso8601String()])]);
                $sent += (int) Notifier::queued($log);
            });

        $this->components->info("Points expiring: {$sent} notices queued.");

        return self::SUCCESS;
    }

    /** The last expiry moment an earlier notice to the member covered. */
    private function coveredUntil(int $userId): ?CarbonInterface
    {
        $until = NotificationLog::query()
            ->where('template', 'points-expiring')
            ->where('user_id', $userId)
            ->latest('id')
            ->first()
            ?->meta['until'] ?? null;

        return is_string($until) ? Carbon::parse($until) : null;
    }
}
