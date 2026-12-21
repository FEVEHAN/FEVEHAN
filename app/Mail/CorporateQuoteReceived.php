<?php

namespace App\Mail;

use App\Models\CorporateQuote;
use Illuminate\Mail\Mailables\Address;

/**
 * Kurumsal hediye teklif talebi alındı. Olay: CorporateQuoteSubmitted.
 *
 * Design system: design-system/emails/corporate-quote-received.html (75-emails.md).
 */
class CorporateQuoteReceived extends ShopMailable
{
    public function __construct(public CorporateQuote $quote)
    {
        $this->locale($quote->locale);
    }

    public function subjectLine(): string
    {
        return __('Teklif Talebiniz Alındı · :number', ['number' => $this->quote->number]);
    }

    public function preheader(): string
    {
        return __('1 iş günü içinde teklif göndereceğiz.');
    }

    protected function data(): array
    {
        $quote = $this->quote;

        return [
            'rows' => array_values(array_filter([
                [__('Talep Numarası'), $quote->number],
                filled($quote->company) ? [__('Şirket'), $quote->company] : null,
                $quote->quantity !== null ? [__('Adet'), number_text($quote->quantity)] : null,
                $quote->budget_per_person !== null ? [__('Bütçe (kişi başı)'), money($quote->budget_per_person, false)] : null,
                $quote->delivery_date !== null ? [__('Teslim Tarihi'), date_text($quote->delivery_date)] : null,
            ])),
            'sampleFrom' => $this->sampleBoxFrom(),
        ];
    }

    /** The quantity from which the sample box ships free: the top corporate price tier (config shop.corporate_tiers). */
    private function sampleBoxFrom(): int
    {
        return (int) collect(config('shop.corporate_tiers'))->max('min');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->quote->email, $this->quote->name)];
    }
}
