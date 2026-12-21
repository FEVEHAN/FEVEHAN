<?php

namespace App\Events;

use App\Models\ReturnRequest;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The returned parcel arrived and is being checked. E-mail: return-arrived.
 */
class ReturnArrived
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ReturnRequest $returnRequest,
    ) {}
}
