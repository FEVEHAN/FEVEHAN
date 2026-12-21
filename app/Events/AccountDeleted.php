<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An account was deleted; only what the e-mail needs is kept. E-mail: account-deleted.
 */
class AccountDeleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public string $email,
        public string $firstName,
        public string $locale,
    ) {}
}
