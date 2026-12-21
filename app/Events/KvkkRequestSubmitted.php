<?php

namespace App\Events;

use App\Models\KvkkRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A KVKK application was received. E-mail: kvkk-request-received.
 */
class KvkkRequestSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public KvkkRequest $kvkkRequest,
    ) {}
}
