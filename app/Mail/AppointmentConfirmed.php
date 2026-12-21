<?php

namespace App\Mail;

use App\Mail\Support\MailText;
use App\Models\FormSubmission;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Mekân Kokulandırma keşif randevusu; ekip panelden verir (Form Başvuruları › Randevu Ver).
 *
 * Design system: design-system/emails/appointment-confirmed.html (75-emails.md).
 */
class AppointmentConfirmed extends ShopMailable
{
    public function __construct(
        public FormSubmission $submission,
        public CarbonInterface $at,
        public string $place,
        public ?string $note = null,
    ) {
        $this->locale($submission->locale);
    }

    public function subjectLine(): string
    {
        return __('Keşif Randevunuz Onaylandı');
    }

    public function preheader(): string
    {
        return $this->visitTime().'.';
    }

    private function visitTime(): string
    {
        return MailText::dateTime($this->at);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address((string) $this->submission->email, $this->submission->name)];
    }

    protected function data(): array
    {
        return [
            'firstName' => Str::before(trim((string) $this->submission->name), ' '),
            'rows' => [[__('Tarih'), $this->visitTime()], [__('Yer'), $this->place]],
        ];
    }
}
