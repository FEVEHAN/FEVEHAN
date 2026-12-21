<?php

namespace App\Jobs;

use App\Domain\Newsletter\AudienceQuery;
use App\Domain\Newsletter\Newsletters;
use App\Domain\Notifications\Notifier;
use App\Enums\NewsletterStatus;
use App\Filament\Resources\Newsletters\NewsletterResource;
use App\Mail\Newsletter\NewsletterIssue;
use App\Models\Newsletter;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Hands a newsletter to the queue, a hundred people at a time (each job is
 * short, so the queue never thinks it is lost): the subscribers, then the
 * customers. Running twice does no harm: the event key of each message is
 * unique.
 */
class SendNewsletter implements ShouldQueue
{
    use Queueable;

    private const CHUNK = 100;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    /** @param  'subscribers'|'customers'  $stage */
    public function __construct(public int $newsletterId, public string $stage = 'subscribers', public int $after = 0) {}

    public function handle(Notifier $notifier): void
    {
        $newsletter = Newsletter::query()->find($this->newsletterId);

        if ($newsletter?->status !== NewsletterStatus::Sending) {
            return;
        }

        $audience = AudienceQuery::for($newsletter);
        $people = $this->stage === 'subscribers' ? $audience->subscribers()->with('user') : $audience->customers();
        $people = $people->where('id', '>', $this->after)->orderBy('id')->limit(self::CHUNK)->get();

        foreach ($people as $person) {
            $user = $person instanceof User ? $person : $person->user;
            $waiting = $person instanceof NewsletterSubscriber && $person->confirmed_at === null;

            $notifier->send(
                'newsletter-issue',
                $person->email,
                new NewsletterIssue($newsletter, $person->email, $person->first_name ?: $user?->first_name, $waiting ? $person : null),
                $user,
                "newsletter:{$newsletter->id}:".sha1((string) $person->email),
            );
        }

        if ($people->count() === self::CHUNK) {
            self::dispatch($this->newsletterId, $this->stage, (int) $people->last()->getKey());

            return;
        }

        if ($this->stage === 'subscribers') {
            self::dispatch($this->newsletterId, 'customers');

            return;
        }

        $finished = Newsletter::query()->whereKey($newsletter->id)->where('status', NewsletterStatus::Sending)
            ->update(['status' => NewsletterStatus::Sent, 'finished_at' => now()]);

        if ($finished > 0) {
            $figures = Newsletters::figures($newsletter);
            $taken = $figures['sent'] + $figures['queued'];

            self::tell($newsletter, 'success', __('Bülten gönderildi'), $figures['skipped'] > 0
                ? __('“:subject” :count kişiye gidiyor, :skipped kişi atlandı.', ['subject' => $newsletter->subject, 'count' => $taken, 'skipped' => $figures['skipped']])
                : __('“:subject” :count kişiye gidiyor.', ['subject' => $newsletter->subject, 'count' => $taken]));
        }
    }

    public function failed(?Throwable $exception): void
    {
        $newsletter = Newsletter::query()->find($this->newsletterId);

        if ($newsletter?->status !== NewsletterStatus::Sending) {
            return;
        }

        app(Newsletters::class)->stop($newsletter);
        self::tell($newsletter, 'danger', __('Bülten gönderimi durdu'), __('Bir hata oldu. Bülteni açıp “Devam Et” ile kaldığı yerden sürdürün; kimseye iki kez gitmez.'));
    }

    /** The bell of the person who sent it. */
    public static function tell(Newsletter $newsletter, string $status, string $title, string $body): void
    {
        if ($newsletter->sender === null) {
            return;
        }

        Notification::make()
            ->title($title)
            ->body($body)
            ->status($status)
            ->actions([Action::make('open')->label(__('Bülteni Aç'))->url(NewsletterResource::getUrl('view', ['record' => $newsletter], panel: 'admin'))])
            ->sendToDatabase($newsletter->sender);
    }
}
