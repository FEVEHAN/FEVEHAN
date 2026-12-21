<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Facades\URL;

/**
 * Memnuniyet sorusu (NPS), teslimden 21 gün sonra, yılda en çok bir kez, izinli. Otomasyon: automations:satisfaction-survey.
 *
 * Design system: design-system/emails/satisfaction-survey.html (75-emails.md).
 */
class SatisfactionSurvey extends ShopMailable
{
    /** Days the link in the e-mail works. */
    public const LINK_DAYS = 60;

    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function isMarketing(): bool
    {
        return true;
    }

    public function subjectLine(): string
    {
        return __('Bizi Arkadaşınıza Önerir misiniz?');
    }

    public function preheader(): string
    {
        return __('Tek soru, yarım dakika.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $url = URL::temporarySignedRoute('satisfaction', now()->addDays(self::LINK_DAYS), ['order' => $this->order]);

        return ['scores' => array_map(fn (int $score): array => [$score, $url.'&score='.$score], range(0, 10))];
    }
}
