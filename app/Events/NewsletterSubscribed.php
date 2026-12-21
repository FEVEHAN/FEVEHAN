<?php

namespace App\Events;

use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Someone signed up for the newsletter (double opt-in). E-mail: newsletter-confirm.
 */
class NewsletterSubscribed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public NewsletterSubscriber $subscriber,
    ) {}
}
