<?php

namespace App\Mail;

use App\Domain\Assistant\Conversations;
use App\Mail\Support\MailText;
use App\Models\AssistantConversation;
use Illuminate\Mail\Mailables\Address;

/**
 * Alışveriş asistanıyla konuşmanın kaydı (“E-postama Gönder”). Olay:
 * App\Domain\Assistant\Events\TranscriptRequested.
 *
 * Design system: the e-mail layout and its parts (75-emails.md); the
 * messages one by one, time and who wrote them above the text.
 */
class AssistantTranscript extends ShopMailable
{
    public function __construct(public AssistantConversation $conversation, public string $email)
    {
        $this->locale($conversation->locale);
    }

    public function subjectLine(): string
    {
        return __('Konuşma Kaydınız');
    }

    public function preheader(): string
    {
        return __('Alışveriş Asistanı ile konuşmanız, mesaj mesaj.');
    }

    protected function data(): array
    {
        $messages = collect($this->conversation->messages)
            ->reject(fn (array $message): bool => in_array($message['who'] ?? '', ['system'], true))
            ->map(fn (array $message): array => [
                'meta' => collect([
                    isset($message['at']) ? time_text(now()->parse($message['at'])) : null,
                    Conversations::author($message),
                ])->filter()->implode(' · '),
                'text' => Conversations::plain($message),
            ])
            ->filter(fn (array $message): bool => $message['text'] !== '')
            ->values()
            ->all();

        return [
            'messages' => $messages,
            'rows' => [[__('Tarih'), MailText::dateTime($this->conversation->created_at ?? now())]],
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->email, $this->conversation->user?->full_name)];
    }
}
