<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A sign-in from a device not seen before. E-mail: new-device-login.
 */
class NewDeviceLogin
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public string $device,
        public string $ip,
    ) {}
}
