<?php

namespace App\Mail;

use App\Models\KvkkRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * KVKK başvurusu alındı (30 gün içinde yanıt). Olay: KvkkRequestSubmitted.
 *
 * Design system: design-system/emails/kvkk-request-received.html (75-emails.md).
 */
class KvkkRequestReceived extends ShopMailable
{
    public function __construct(public KvkkRequest $kvkkRequest)
    {
        $this->locale($kvkkRequest->locale);
    }

    public function subjectLine(): string
    {
        return __('KVKK Başvurunuz Alındı · :number', ['number' => $this->kvkkRequest->number]);
    }

    public function preheader(): string
    {
        return __('En geç :count gün içinde yanıt vereceğiz.', ['count' => KvkkRequest::ANSWER_DAYS]);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->kvkkRequest->email, $this->kvkkRequest->name)];
    }

    protected function data(): array
    {
        $requests = array_filter((array) $this->kvkkRequest->requests, 'is_string');

        return [
            'requested' => implode(', ', array_map(fn (string $code): string => self::requestText($code), $requests)),
            'reply' => $this->kvkkRequest->reply_by === 'post' ? __('Posta ile') : __('E-posta ile'),
            'submitted' => date_text($this->kvkkRequest->created_at ?? now()),
        ];
    }

    /** A right of KVKK art. 11 as the applicant asked for it ("Verilerimin silinmesi"). */
    private static function requestText(string $code): string
    {
        return match ($code) {
            'learn' => __('Verilerimin işlenip işlenmediğinin bildirilmesi'),
            'info' => __('İşlenen verilerim hakkında bilgi verilmesi'),
            'purpose' => __('İşleme amacının bildirilmesi'),
            'recipients' => __('Verilerimin aktarıldığı üçüncü kişilerin bildirilmesi'),
            'correct' => __('Verilerimin düzeltilmesi'),
            'delete' => __('Verilerimin silinmesi'),
            'notify' => __('Düzeltme ve silmenin aktarılan kişilere bildirilmesi'),
            'object' => __('Otomatik analiz sonucuna itiraz'),
            'damages' => __('Zararın giderilmesi'),
            default => $code,
        };
    }
}
