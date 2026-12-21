<?php

namespace App\Events;

use App\Models\FormSubmission;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A form was sent (wholesale, events, space scenting, early access, careers, box builder). The team is told; the sender gets message-received.
 */
class FormSubmitted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public FormSubmission $submission,
    ) {}
}
