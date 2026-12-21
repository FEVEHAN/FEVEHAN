<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A one-time login code was asked for. E-mail: login-code.
 */
class LoginCodeRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public string $email,
        public string $code,
        public ?User $user = null,
    ) {}
}
