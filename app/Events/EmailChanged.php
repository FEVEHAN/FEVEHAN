<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The e-mail address changed. E-mail: email-changed (to the old address).
 */
class EmailChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public string $oldEmail,
    ) {}
}
