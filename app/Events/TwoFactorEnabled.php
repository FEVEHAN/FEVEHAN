<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Two-step verification was turned on. E-mail: two-factor-enabled.
 */
class TwoFactorEnabled
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
    ) {}
}
