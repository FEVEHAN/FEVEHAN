<?php

namespace App\Domain\Assistant\Events;

use App\Models\AssistantConversation;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * “E-postama Gönder” on the assistant: the member asked for the
 * conversation by e-mail. E-mail: the transcript, to email.
 */
class TranscriptRequested
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public AssistantConversation $conversation,
        public string $email,
    ) {}
}
