<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A passkey was added. E-mail: passkey-added.
 */
class PasskeyAdded
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        /** “iCloud Anahtar Zinciri”: the name the authenticator gave the passkey. */
        public ?string $passkeyName = null,
        /** “Safari · MacBook”: where it was added. */
        public ?string $device = null,
    ) {}
}
