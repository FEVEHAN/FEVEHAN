<?php

namespace App\Mail;

use App\Domain\Content\ContactTopics;
use App\Mail\Support\MailText;
use App\Models\ContactRequest;
use App\Models\FormSubmission;
use Illuminate\Mail\Mailables\Address;

/**
 * İletişim mesajı ya da form alındı. Olay: ContactSubmitted, FormSubmitted.
 *
 * Design system: design-system/emails/message-received.html (75-emails.md).
 */
class MessageReceived extends ShopMailable
{
    public function __construct(public ContactRequest|FormSubmission $inquiry)
    {
        $this->locale($inquiry->locale);
    }

    public function subjectLine(): string
    {
        return $this->inquiry instanceof ContactRequest
            ? __('Mesajınızı Aldık · :number', ['number' => $this->inquiry->number])
            : __('Mesajınızı Aldık');
    }

    public function preheader(): string
    {
        return __('Hafta içi 1 iş günü içinde yanıt vereceğiz.');
    }

    protected function data(): array
    {
        $inquiry = $this->inquiry;
        $isContact = $inquiry instanceof ContactRequest;
        $topic = $isContact ? ContactTopics::label($inquiry->topic) : $inquiry->type?->label();
        $text = $isContact ? $inquiry->message : ($inquiry->data['message'] ?? null);

        return [
            'rows' => array_values(array_filter([
                $isContact && filled($inquiry->number) ? [__('Talep Numarası'), $inquiry->number] : null,
                filled($topic) ? [__('Konu'), $topic] : null,
                [__('Tarih'), MailText::dateTime($inquiry->created_at ?? now())],
            ])),
            'quote' => is_string($text) && filled($text) ? $text : null,
        ];
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->inquiry->email, $this->inquiry->name)];
    }
}
