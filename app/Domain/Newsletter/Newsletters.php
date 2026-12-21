<?php

namespace App\Domain\Newsletter;

use App\Enums\NewsletterAudience;
use App\Enums\NewsletterStatus;
use App\Enums\NotificationStatus;
use App\Jobs\SendNewsletter;
use App\Mail\Newsletter\NewsletterIssue;
use App\Models\Coupon;
use App\Models\Newsletter;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * The life of a newsletter: draft → (scheduled) → sending → sent, with a
 * stop on the way. A change of status is one conditional update, so two
 * clicks or two workers never start the same newsletter twice; a message
 * never goes twice to one address (the notification_log event key), so
 * going on after a stop or a failure picks up where it was.
 */
class Newsletters
{
    /** Why it cannot be sent as it stands; empty when it can. @return list<string> */
    public function problems(Newsletter $newsletter): array
    {
        $problems = [];

        if ($newsletter->audienceList() === []) {
            $problems[] = __('Kime gideceğini seçin.');
        } elseif (AudienceQuery::for($newsletter)->count() === 0) {
            $problems[] = __('Seçtiğiniz grupta kimse yok.');
        }

        if (filled($newsletter->coupon_code) && ! Coupon::query()->active()->where('code', $newsletter->coupon_code)->exists()) {
            $problems[] = __(':code kuponu etkin değil ya da süresi dolmuş.', ['code' => $newsletter->coupon_code]);
        }

        $missing = count((array) $newsletter->product_ids) - $newsletter->products()->count();

        if ($missing > 0) {
            $problems[] = __('Seçtiğiniz :count ürün satışta değil.', ['count' => $missing]);
        }

        return $problems;
    }

    /** Starts sending now. */
    public function start(Newsletter $newsletter, ?User $by = null): void
    {
        $this->assertSendable($newsletter);

        $this->move($newsletter, [NewsletterStatus::Draft, NewsletterStatus::Scheduled], [
            'status' => NewsletterStatus::Sending,
            'recipients_total' => AudienceQuery::for($newsletter)->count(),
            'started_at' => now(),
            'finished_at' => null,
            'sent_by' => $by?->getKey() ?? $newsletter->sent_by,
        ]);

        SendNewsletter::dispatch($newsletter->getKey())->afterCommit();
    }

    public function schedule(Newsletter $newsletter, CarbonInterface $at, ?User $by = null): void
    {
        $this->assertSendable($newsletter);

        if ($at->isPast()) {
            throw ValidationException::withMessages(['scheduled_at' => __('Gelecekte bir zaman seçin.')]);
        }

        $this->move($newsletter, [NewsletterStatus::Draft], [
            'status' => NewsletterStatus::Scheduled,
            'scheduled_at' => $at,
            'sent_by' => $by?->getKey(),
        ]);
    }

    /** Back to a draft that can be edited. */
    public function unschedule(Newsletter $newsletter): void
    {
        $this->move($newsletter, [NewsletterStatus::Scheduled], ['status' => NewsletterStatus::Draft, 'scheduled_at' => null]);
    }

    /** Messages still in the queue do not leave either (NewsletterIssue::send). */
    public function stop(Newsletter $newsletter): void
    {
        $this->move($newsletter, [NewsletterStatus::Sending, NewsletterStatus::Sent], ['status' => NewsletterStatus::Stopped, 'finished_at' => now()]);
    }

    /** Goes on with the people it has not reached; the failed ones are tried again. */
    public function resume(Newsletter $newsletter): void
    {
        $this->move($newsletter, [NewsletterStatus::Stopped, NewsletterStatus::Sent], ['status' => NewsletterStatus::Sending, 'finished_at' => null]);

        $newsletter->logs()->where('status', NotificationStatus::Failed)->delete();
        SendNewsletter::dispatch($newsletter->getKey())->afterCommit();
    }

    /** Starts the scheduled newsletters whose time has come (newsletters:send, every minute). */
    public function sendDue(): int
    {
        $started = 0;

        foreach (Newsletter::query()->where('status', NewsletterStatus::Scheduled)->where('scheduled_at', '<=', now())->get() as $newsletter) {
            try {
                $this->start($newsletter);
                $started++;
            } catch (ValidationException $exception) {
                /* Something changed since it was planned (a coupon ended): back to a draft, and its sender is told. */
                $newsletter->refresh();

                if ($newsletter->status === NewsletterStatus::Scheduled) {
                    $this->unschedule($newsletter);
                    SendNewsletter::tell($newsletter, 'danger', __('Planlanan bülten gönderilmedi'), collect($exception->errors())->flatten()->implode(' '));
                }
            }
        }

        return $started;
    }

    /** One copy, now, with [Deneme] before the subject; it is in no figures. */
    public function sendTest(Newsletter $newsletter, string $address, ?string $firstName = null): void
    {
        Mail::mailer()->sendNow(new NewsletterIssue($newsletter, $address, $firstName, test: true));
    }

    /**
     * The figures: how many are sent, queued, failed, skipped, and why.
     *
     * @return array{sent: int, queued: int, failed: int, skipped: int, reasons: array<string, int>}
     */
    public static function figures(Newsletter $newsletter): array
    {
        $counts = $newsletter->logs()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $reasons = [];

        if ((int) ($counts['skipped'] ?? 0) > 0) {
            foreach (['consent', 'frequency', 'monthly'] as $reason) {
                $reasons[$reason] = $newsletter->logs()->where('status', NotificationStatus::Skipped)->where('meta->reason', $reason)->count();
            }
        }

        return [
            'sent' => (int) ($counts['sent'] ?? 0),
            'queued' => (int) ($counts['queued'] ?? 0),
            'failed' => (int) ($counts['failed'] ?? 0),
            'skipped' => (int) ($counts['skipped'] ?? 0),
            'reasons' => array_filter($reasons),
        ];
    }

    /** People without a confirmed subscription are chosen. */
    public static function reachesPending(Newsletter $newsletter): bool
    {
        return $newsletter->reaches(NewsletterAudience::Pending);
    }

    private function assertSendable(Newsletter $newsletter): void
    {
        if (($problems = $this->problems($newsletter)) !== []) {
            throw ValidationException::withMessages(['newsletter' => $problems]);
        }
    }

    /**
     * @param  list<NewsletterStatus>  $from
     * @param  array<string, mixed>  $values
     */
    private function move(Newsletter $newsletter, array $from, array $values): void
    {
        $free = Newsletter::query()->whereKey($newsletter->getKey())->whereIn('status', $from)->update(['status' => $values['status']]);

        if ($free === 0) {
            throw ValidationException::withMessages(['newsletter' => __('Bültenin durumu bu arada değişti; sayfayı yenileyin.')]);
        }

        $newsletter->forceFill($values)->save();
    }
}
