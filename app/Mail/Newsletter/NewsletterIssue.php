<?php

namespace App\Mail\Newsletter;

use App\Domain\Notifications\Notifier;
use App\Enums\CouponType;
use App\Enums\NewsletterStatus;
use App\Enums\NotificationStatus;
use App\Mail\ShopMailable;
use App\Mail\Support\MailLines;
use App\Models\Coupon;
use App\Models\Newsletter;
use App\Models\NewsletterSubscriber;
use App\Models\NotificationLog;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * One copy of a newsletter written in the panel (İzinli). Not one of the
 * design system's e-mails, so it sits in its own folder; it uses their
 * frame and components. {ad} in its texts is the reader's first name.
 */
class NewsletterIssue extends ShopMailable
{
    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    /** @param  NewsletterSubscriber|null  $waiting  a subscriber who has not confirmed yet: gets the confirmation link too */
    public function __construct(
        public Newsletter $newsletter,
        public string $email,
        public ?string $firstName = null,
        public ?NewsletterSubscriber $waiting = null,
        public bool $test = false,
    ) {
        $this->locale($newsletter->locale);
    }

    /**
     * Between the queue and the inbox things change: a stopped newsletter
     * does not leave (its row goes, so going on reaches the person), and
     * neither does one to someone who has unsubscribed since.
     */
    public function send($mailer)
    {
        $log = $this->viewData[Notifier::LOG_KEY] ?? null;

        if (! $this->test && $log !== null) {
            if (Newsletter::query()->whereKey($this->newsletter->getKey())->where('status', NewsletterStatus::Stopped)->exists()) {
                NotificationLog::query()->whereKey($log)->delete();

                return null;
            }

            if (! app(Notifier::class)->hasMarketingConsent($this->email, pending: $this->reachesPending())) {
                NotificationLog::query()->whereKey($log)->first()?->update(['status' => NotificationStatus::Skipped, 'meta' => ['reason' => 'consent']]);

                return null;
            }
        }

        return parent::send($mailer);
    }

    public function subjectLine(): string
    {
        $subject = trim((string) preg_replace('/\s+/u', ' ', $this->personal((string) $this->newsletter->subject)));

        return $this->test ? '['.__('Deneme').'] '.$subject : $subject;
    }

    /** The preview text, else the beginning of the newsletter. */
    public function preheader(): string
    {
        $text = filled($this->newsletter->preheader)
            ? $this->newsletter->preheader
            : html_entity_decode(strip_tags(str_replace('</p>', ' ', (string) $this->newsletter->body)), ENT_QUOTES | ENT_HTML5);

        return Str::limit(trim((string) preg_replace('/\s+/u', ' ', $this->personal($text))), 140);
    }

    public function isMarketing(): bool
    {
        return true;
    }

    /** The panel chose to write also to those who ticked the consent box but have not confirmed. */
    public function reachesPending(): bool
    {
        return $this->waiting !== null;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->email, $this->firstName)];
    }

    protected function data(): array
    {
        $coupon = filled($this->newsletter->coupon_code)
            ? Coupon::query()->where('code', $this->newsletter->coupon_code)->first()
            : null;

        return [
            'heading' => $this->personal((string) $this->newsletter->heading),
            'body' => new HtmlString($this->personal(NewsletterHtml::render((string) $this->newsletter->body), html: true)),
            'image' => filled($this->newsletter->image) ? url(Storage::disk('public')->url($this->newsletter->image)) : null,
            'lines' => MailLines::fromProducts($this->newsletter->products()),
            'coupon' => $coupon,
            'discount' => match ($coupon?->type) {
                CouponType::Percent => __(':discount indirim kodunuz', ['discount' => percent($coupon->value)]),
                CouponType::Amount => __(':discount indirim kodunuz', ['discount' => money($coupon->value, false)]),
                CouponType::FreeShipping => __('Ücretsiz kargo kodunuz'),
                default => null,
            },
            'buttonUrl' => NewsletterHtml::address((string) $this->newsletter->button_url),
            'confirmUrl' => $this->waiting?->confirmUrl(),
        ];
    }

    /** {ad} → the first name; without one the word goes with its space ("Merhaba {ad}," → "Merhaba,"). */
    private function personal(string $text, bool $html = false): string
    {
        $name = trim((string) $this->firstName);

        if ($name !== '') {
            return str_replace('{ad}', $html ? e($name) : $name, $text);
        }

        return (string) preg_replace(['/(^|>)\{ad\}[,!]?\s*/u', '/[\s\x{00A0}]?\{ad\}/u'], ['$1', ''], $text);
    }
}
