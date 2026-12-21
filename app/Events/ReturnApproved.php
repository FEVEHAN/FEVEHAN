<?php

namespace App\Events;

use App\Models\ReturnRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A return was approved and has a return code. E-mail: return-label (SMS: the code).
 */
class ReturnApproved
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ReturnRequest $returnRequest,
    ) {}
}
