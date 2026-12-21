<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The membership tier went up. E-mail: tier-upgraded.
 */
class TierUpgraded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public string $tier,
    ) {}
}
