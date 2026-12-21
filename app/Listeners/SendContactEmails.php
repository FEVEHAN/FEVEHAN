<?php

namespace App\Listeners;

use App\Domain\Assistant\Events\TranscriptRequested;
use App\Domain\Notifications\Notifier;
use App\Events\ContactSubmitted;
use App\Events\CorporateQuoteSubmitted;
use App\Events\FormSubmitted;
use App\Mail\AssistantTranscript;
use App\Mail\CorporateQuoteReceived;
use App\Mail\MessageReceived;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;

/** The sender's copy of a contact message, a corporate quote request or another form (75-emails.md › İletişim), and the assistant's transcript. */
#[DeleteWhenMissingModels]
class SendContactEmails implements ShouldQueueAfterCommit
{
    public function __construct(
        private Notifier $notifier,
    ) {}

    /** “E-postama Gönder”: each press sends the conversation as it stands (one a minute at most). */
    public function handleTranscriptRequested(TranscriptRequested $event): void
    {
        $conversation = $event->conversation;

        $this->notifier->send(
            'assistant-transcript',
            $event->email,
            new AssistantTranscript($conversation, $event->email),
            $conversation->user,
            'assistant-transcript:'.$conversation->token.':'.count((array) $conversation->messages).':'.now()->format('YmdHi'),
        );
    }

    public function handleContactSubmitted(ContactSubmitted $event): void
    {
        $request = $event->contactRequest;

        $this->notifier->send('message-received', (string) $request->email, new MessageReceived($request), $request->user, 'message-received:'.$request->number);
    }

    public function handleCorporateQuoteSubmitted(CorporateQuoteSubmitted $event): void
    {
        $quote = $event->quote;

        $this->notifier->send('corporate-quote-received', (string) $quote->email, new CorporateQuoteReceived($quote), $quote->user, 'corporate-quote-received:'.$quote->number);
    }

    public function handleFormSubmitted(FormSubmitted $event): void
    {
        $submission = $event->submission;

        $this->notifier->send('message-received', (string) $submission->email, new MessageReceived($submission), $submission->user, 'message-received:form:'.$submission->id);
    }
}
