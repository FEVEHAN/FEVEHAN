<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A customer removed a saved card (account › Kayıtlı Kartlarım). The row
 * is already gone; the payment provider's listener deletes the stored
 * card there too (iyzico: cardUserKey + cardToken). No e-mail.
 */
class SavedCardRemoved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public string $provider,
        public string $token,
        public string $label,
    ) {}
}
