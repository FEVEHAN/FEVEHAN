<?php

namespace App\Domain\Notifications;

use App\Domain\Notifications\Push\PushMessage;
use App\Domain\Notifications\Push\WebPushes;
use App\Domain\Notifications\Sms\SendSms;
use App\Enums\NotificationStatus;
use App\Mail\Newsletter\NewsletterIssue;
use App\Mail\ShopMailable;
use App\Models\NewsletterSubscriber;
use App\Models\NotificationLog;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/**
 * The one way a customer or team message leaves the shop
 * (docs/30-operations/40-automations.md): every message is written to
 * notification_log under an event key that is unique, so the same event
 * never goes twice; commercial e-mails (75-emails.md "(İzinli)") need
 * marketing consent and the reminder's own switch (MessagePreferences),
 * respect the sending hours and the frequency limits; the e-mail itself
 * is queued (after the open transaction commits).
 *
 * send() returns null when the event key was already used (or the
 * address is unusable), otherwise the log row: status queued, or skipped
 * with meta.reason consent|preference|frequency|monthly, or failed.
 */
class Notifier
{
    /** The newsletters written in the panel (App\Domain\Newsletter). */
    public const NEWSLETTER = 'newsletter-issue';

    /** Commercial templates: İYS e-mail consent, sending hours and frequency limits apply. */
    public const MARKETING = [
        'abandoned-cart',
        'abandoned-cart-reminder',
        'browse-abandonment',
        'reorder-reminder',
        'date-reminder',
        'favourites-update',
        'newsletter-welcome',
        'coupon-assigned',
        'satisfaction-survey',
        self::NEWSLETTER,
    ];

    /** Commercial templates that answer the person's own action right away (no sending hours, no limits). */
    public const IMMEDIATE = [
        'newsletter-welcome',
    ];

    /** View data key that ties a sent message back to its log row (MarkNotificationSent). */
    public const LOG_KEY = 'notificationLogId';

    public function __construct(
        private AutomationSettings $settings,
        private WebPushes $pushes,
    ) {}

    public function send(string $template, string $email, Mailable $mail, ?User $user, string $eventKey, string $channel = 'mail'): ?NotificationLog
    {
        $email = Str::lower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || NotificationLog::alreadySent($eventKey)) {
            return null;
        }

        $log = $this->claim($eventKey, [
            'user_id' => $user?->id,
            'email' => $email,
            'template' => $template,
            'channel' => $channel,
        ] + ($mail instanceof NewsletterIssue ? ['newsletter_id' => $mail->newsletter->getKey()] : []));

        if ($log === null) {
            return null;
        }

        $sendAt = null;

        if ($this->isMarketing($template) || ($mail instanceof ShopMailable && $mail->isMarketing())) {
            $reason = match (true) {
                ! $this->hasMarketingConsent($email, $user, $mail instanceof NewsletterIssue && $mail->reachesPending()) => 'consent',
                ! MessagePreferences::allows($template, $email, $user) => 'preference',
                $template === self::NEWSLETTER && $this->overMonthlyLimit($email, $user, $log) => 'monthly',
                ! $this->isImmediate($template) && $this->overFrequencyLimit($email, $log) => 'frequency',
                default => null,
            };

            if ($reason !== null) {
                return $this->skip($log, $reason);
            }

            $sendAt = $this->isImmediate($template) ? null : $this->marketingSendTime();
        }

        try {
            if ($mail->locale === null && $user?->locale !== null) {
                $mail->locale($user->locale);
            }

            $mail->with(self::LOG_KEY, $log->id);

            if (method_exists($mail, 'afterCommit')) {
                $mail->afterCommit();
            }

            /* A shop e-mail addresses itself (its envelope); any other one goes to $email. */
            $mailer = $mail instanceof ShopMailable ? Mail::mailer() : Mail::to($email);

            if ($sendAt !== null) {
                $mailer->later($sendAt, $mail);
                $log->update(['meta' => array_merge($log->meta ?? [], ['send_at' => $sendAt->toIso8601String()])]);
            } else {
                $mailer->queue($mail);
            }
        } catch (Throwable $exception) {
            report($exception);
            $log->update(['status' => NotificationStatus::Failed, 'meta' => array_merge($log->meta ?? [], ['error' => Str::limit($exception->getMessage(), 240)])]);
        }

        return $log;
    }

    /**
     * A transactional SMS (transfer reminder, return code, new device):
     * logged under its own event key, handed to the provider by a queued job.
     */
    public function sms(string $template, ?string $phone, string $message, ?User $user, string $eventKey): ?NotificationLog
    {
        $phone = self::normalizePhone($phone);

        if ($phone === null || NotificationLog::alreadySent($eventKey)) {
            return null;
        }

        $log = $this->claim($eventKey, [
            'user_id' => $user?->id,
            'email' => $user?->email,
            'template' => $template,
            'channel' => 'sms',
            'meta' => ['phone' => Sms\LogSmsSender::mask($phone)],
        ]);

        if ($log === null) {
            return null;
        }

        try {
            SendSms::dispatch($log->id, $phone, $message)->afterCommit();
        } catch (Throwable $exception) {
            report($exception);
            $log->update(['status' => NotificationStatus::Failed]);
        }

        return $log;
    }

    /**
     * A notification to the customer's browsers (60-web-push.md), sent now
     * (callers are queued jobs or scheduled commands); false when none of
     * them took it, so the caller can fall back to the e-mail.
     */
    public function push(string $template, ?User $user, PushMessage $message, string $eventKey): bool
    {
        if ($user === null || ! WebPushes::reaches($user) || NotificationLog::alreadySent($eventKey)) {
            return false;
        }

        $log = $this->claim($eventKey, [
            'user_id' => $user->id,
            'email' => $user->email,
            'template' => $template,
            'channel' => 'push',
        ]);

        if ($log === null) {
            return false;
        }

        $sent = $this->pushes->send($user, $message);
        $log->update($sent ? ['status' => NotificationStatus::Sent, 'sent_at' => now()] : ['status' => NotificationStatus::Failed]);

        return $sent;
    }

    /** The message is on its way (not a repeat, not skipped, not failed). */
    public static function queued(?NotificationLog $log): bool
    {
        return $log !== null && in_array($log->status, [NotificationStatus::Queued, NotificationStatus::Sent], true);
    }

    public function isMarketing(string $template): bool
    {
        return in_array($template, self::MARKETING, true);
    }

    public function isImmediate(string $template): bool
    {
        return in_array($template, self::IMMEDIATE, true);
    }

    /**
     * E-mail marketing consent (İYS): the account's switch or a confirmed
     * newsletter subscription. An unsubscribe that came after the account's
     * consent wins (one-click "Abonelikten çıkın"). $pending also counts a
     * subscriber who ticked the consent box but has not pressed the link yet:
     * only for a newsletter the panel sends to them on purpose.
     */
    public function hasMarketingConsent(string $email, ?User $user = null, bool $pending = false): bool
    {
        $email = Str::lower(trim($email));

        if ($user === null || Str::lower((string) $user->email) !== $email) {
            $user = User::query()->where('email', $email)->first();
        }

        $subscriber = NewsletterSubscriber::query()->where('email', $email)->latest('id')->first();

        if ($subscriber?->unsubscribed_at !== null
            && ($user?->marketing_consented_at === null || $subscriber->unsubscribed_at->greaterThan($user->marketing_consented_at))) {
            return false;
        }

        if ($user?->marketing_email === true) {
            return true;
        }

        return $subscriber !== null && $subscriber->unsubscribed_at === null
            && ($subscriber->confirmed_at !== null || ($pending && $subscriber->consented_at !== null));
    }

    /** Null inside the sending hours, otherwise the next opening (08:00). */
    public function marketingSendTime(?CarbonInterface $now = null): ?CarbonInterface
    {
        $now ??= now();
        $start = $this->settings->timeOn('marketing', 'window_start', $now, '08:00');
        $end = $this->settings->timeOn('marketing', 'window_end', $now, '21:00');

        if ($now->lessThan($start)) {
            return $start;
        }

        if ($now->greaterThanOrEqualTo($end)) {
            return $start->copy()->addDay();
        }

        return null;
    }

    /** +90 532 123 45 67, 0532 … → +905321234567; null when it is not a phone number. */
    public static function normalizePhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with(trim($phone), '+')) {
            $normalized = '+'.$digits;
        } elseif (str_starts_with($digits, '0') && strlen($digits) === 11) {
            $normalized = '+9'.$digits;
        } elseif (strlen($digits) === 10 && str_starts_with($digits, '5')) {
            $normalized = '+90'.$digits;
        } else {
            $normalized = '+'.$digits;
        }

        return preg_match('/^\+[1-9]\d{7,14}$/', $normalized) === 1 ? $normalized : null;
    }

    /**
     * Writes the log row; null when another process holds the key.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function claim(string $eventKey, array $attributes): ?NotificationLog
    {
        $log = NotificationLog::query()->createOrFirst(
            ['event_key' => Str::limit($eventKey, 160, '')],
            $attributes + ['status' => NotificationStatus::Queued],
        );

        return $log->wasRecentlyCreated ? $log : null;
    }

    private function skip(NotificationLog $log, string $reason): NotificationLog
    {
        $log->update([
            'status' => NotificationStatus::Skipped,
            'meta' => array_merge($log->meta ?? [], ['reason' => $reason]),
        ]);

        return $log;
    }

    /** Newsletters in one calendar month: two, or one for a person who asked for one (E-posta Tercihleri). */
    private function overMonthlyLimit(string $email, ?User $user, NotificationLog $log): bool
    {
        $frequency = MessagePreferences::of($user, NewsletterSubscriber::query()->where('email', $email)->first())['marketing_frequency'];

        return NotificationLog::query()
            ->where('email', $email)
            ->whereKeyNot($log->id)
            ->where('template', self::NEWSLETTER)
            ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
            ->where('created_at', '>=', now()->startOfMonth())
            ->count() >= ($frequency === 'once' ? 1 : 2);
    }

    /** Weekly and same-day limits of commercial e-mail to one address. */
    private function overFrequencyLimit(string $email, NotificationLog $log): bool
    {
        $recent = NotificationLog::query()
            ->where('email', $email)
            ->whereKeyNot($log->id)
            ->whereIn('template', array_diff(self::MARKETING, self::IMMEDIATE))
            ->whereIn('status', [NotificationStatus::Queued, NotificationStatus::Sent])
            ->where('created_at', '>=', now()->subDays(7))
            ->pluck('created_at');

        $weekly = $this->settings->integer('marketing', 'weekly_limit', 2);
        $daily = $this->settings->integer('marketing', 'daily_limit', 1);

        return ($weekly > 0 && $recent->count() >= $weekly)
            || ($daily > 0 && $recent->filter(fn (CarbonInterface $at): bool => $at->isToday())->count() >= $daily);
    }
}
