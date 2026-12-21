<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The customer asked for a copy of their data (KVKK). A job builds it; e-mail: data-export-ready.
 */
class DataExportRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
    ) {}
}
