<?php

namespace App\Mail;

use App\Mail\Support\SignedLinks;
use App\Models\NewsletterSubscriber;
use Illuminate\Mail\Mailables\Address;

/**
 * Bülten çift onayı: onaylanmadan kampanya e-postası gitmez. Olay: NewsletterSubscribed.
 *
 * Design system: design-system/emails/newsletter-confirm.html (75-emails.md).
 */
class NewsletterConfirm extends ShopMailable
{
    public function __construct(public NewsletterSubscriber $subscriber)
    {
        $this->locale($subscriber->locale);
    }

    public function subjectLine(): string
    {
        return __('Aboneliğinizi Onaylayın');
    }

    public function preheader(): string
    {
        return __('Kampanya e-postaları için onayınız gerekiyor.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->subscriber->email, $this->subscriber->first_name)];
    }

    protected function data(): array
    {
        return [
            'confirmUrl' => SignedLinks::confirmNewsletter($this->subscriber),
            'validDays' => SignedLinks::NEWSLETTER_DAYS,
        ];
    }
}
