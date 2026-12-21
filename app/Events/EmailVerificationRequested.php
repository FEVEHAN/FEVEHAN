<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The e-mail address needs to be verified (sign-up or change). E-mail: verify-email.
 */
class EmailVerificationRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
    ) {}
}
