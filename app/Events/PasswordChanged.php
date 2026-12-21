<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The password changed. E-mail: password-changed.
 */
class PasswordChanged
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
    ) {}
}
