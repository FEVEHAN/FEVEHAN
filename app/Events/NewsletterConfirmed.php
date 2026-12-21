<?php

namespace App\Events;

use App\Models\NewsletterSubscriber;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The newsletter sign-up was confirmed. E-mail: newsletter-welcome (with the welcome code).
 */
class NewsletterConfirmed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public NewsletterSubscriber $subscriber,
    ) {}
}
