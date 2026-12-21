<?php

namespace App\Events;

use App\Models\ContactRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A contact message was received. E-mail: message-received. live: the
 * customer waits in live support, so the panel's bell rings for that
 * instead (CustomerWaiting).
 */
class ContactSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ContactRequest $contactRequest,
        public bool $live = false,
    ) {}
}
