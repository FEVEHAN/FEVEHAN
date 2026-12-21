<?php

namespace App\Mail;

use App\Models\FormSubmission;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Düğün ve Özel Günler siparişi onaylandı; ekip panelden gönderir (Form Başvuruları › Etkinliği Onayla).
 *
 * Design system: design-system/emails/event-confirmed.html (75-emails.md).
 */
class EventConfirmed extends ShopMailable
{
    public function __construct(
        public FormSubmission $submission,
        public CarbonInterface $deliverOn,
        public int $quantity,
        public ?string $note = null,
    ) {
        $this->locale($submission->locale);
    }

    public function subjectLine(): string
    {
        return __('Etkinlik Siparişiniz Onaylandı');
    }

    public function preheader(): string
    {
        return __('Teslim tarihi: :date.', ['date' => date_text($this->deliverOn)]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address((string) $this->submission->email, $this->submission->name)];
    }

    protected function data(): array
    {
        $date = data_get($this->submission->data, 'event_date');

        return [
            'firstName' => Str::before(trim((string) $this->submission->name), ' '),
            'rows' => array_values(array_filter([
                [__('Etkinlik Tarihi'), filled($date) ? date_text($date) : ''],
                [__('Teslim Tarihi'), date_text($this->deliverOn)],
                [__('Adet'), number_text($this->quantity)],
            ], fn (array $row): bool => $row[1] !== '')),
        ];
    }
}
