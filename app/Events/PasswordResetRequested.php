<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A password reset link was asked for. E-mail: password-reset.
 */
class PasswordResetRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public string $token,
    ) {}
}
