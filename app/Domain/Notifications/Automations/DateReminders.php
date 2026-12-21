<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Mail\DateReminder;
use App\Models\Occasion;
use App\Models\Reminder;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Özel Gün Hatırlatma (40-automations.md): the important days and the
 * personal dates a customer switched on (Reminder kinds "occasion" and
 * "personal"; "refill" belongs to RefillReminders). The e-mail goes the
 * reminder's own days_before the date, once per date: the event key holds
 * the date, so a yearly reminder writes to the customer again next year.
 * A send day missed by up to GRACE_DAYS (a stopped queue) still goes while
 * the date itself has not passed.
 *
 * Every run first moves the important days that passed to their next date
 * (Occasion::advance()).
 */
class DateReminders
{
    public const GRACE_DAYS = 2;

    public function __construct(
        private Notifier $notifier,
        private AutomationSettings $settings,
    ) {}

    /** The passed important days move on to their next date; returns how many moved. */
    public function advanceOccasions(?CarbonInterface $today = null): int
    {
        $moved = 0;

        Occasion::query()->orderBy('id')->each(function (Occasion $occasion) use ($today, &$moved): void {
            $moved += (int) $occasion->advance($today);
        });

        return $moved;
    }

    /** Returns how many e-mails were queued. */
    public function run(?CarbonInterface $today = null): int
    {
        $today = CarbonImmutable::instance($today ?? now())->startOfDay();
        $this->advanceOccasions($today);

        if (! $this->settings->enabled('reminders')) {
            return 0;
        }

        $sent = 0;

        Reminder::query()
            ->with(['user', 'occasion'])
            ->active()
            ->whereIn('kind', ['occasion', 'personal'])
            ->whereHas('user', fn ($query) => $query->whereNull('deletion_requested_at'))
            ->chunkById(100, function ($reminders) use ($today, &$sent): void {
                foreach ($reminders as $reminder) {
                    $sent += (int) $this->remind($reminder, $today);
                }
            });

        return $sent;
    }

    private function remind(Reminder $reminder, CarbonImmutable $today): bool
    {
        $date = $this->dateOf($reminder, $today);

        if ($date === null || $reminder->user === null) {
            return false;
        }

        $sendOn = $date->subDays($reminder->days_before);

        if ($sendOn->greaterThan($today) || $date->lessThan($today) || $sendOn->lessThan($today->subDays(self::GRACE_DAYS))) {
            return false;
        }

        $log = $this->notifier->send(
            'date-reminder',
            $reminder->user->email,
            new DateReminder($reminder->user, $reminder, $date, (int) $today->diffInDays($date)),
            $reminder->user,
            'date-reminder:'.$reminder->getKey().':'.$date->toDateString(),
        );

        if ($log !== null) {
            $reminder->forceFill(['last_sent_at' => now()])->save();
        }

        return Notifier::queued($log);
    }

    /** The date to come: an important day's next date, or the customer's own date (rolled to this or next year when it repeats). */
    private function dateOf(Reminder $reminder, CarbonImmutable $today): ?CarbonImmutable
    {
        if ($reminder->kind === 'occasion') {
            return $reminder->occasion?->next_date !== null ? CarbonImmutable::instance($reminder->occasion->next_date)->startOfDay() : null;
        }

        $date = CarbonImmutable::instance($reminder->remind_on)->startOfDay();

        while ($reminder->repeats_yearly && $date->lessThan($today)) {
            $date = $date->addYearNoOverflow();
        }

        return $date;
    }
}
