<?php

namespace App\Events;

use App\Models\CorporateQuote;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A corporate gift quote was requested. E-mail: corporate-quote-received.
 */
class CorporateQuoteSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public CorporateQuote $quote,
    ) {}
}
