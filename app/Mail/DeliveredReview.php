<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Mail\Mailables\Address;

/**
 * Teslim edildi ve değerlendirme isteği (teslimden 3 gün sonra). Otomasyon: OrderDelivered.
 *
 * Design system: design-system/emails/delivered-review.html (75-emails.md).
 */
class DeliveredReview extends ShopMailable
{
    public function __construct(public Order $order)
    {
        $this->locale($order->locale);
    }

    public function subjectLine(): string
    {
        return __('Siparişiniz Teslim Edildi · :number', ['number' => $this->order->number]);
    }

    public function preheader(): string
    {
        return __('Kokuları nasıl buldunuz?');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::orderRecipient($this->order)];
    }

    protected function data(): array
    {
        $product = $this->order->items->first()?->name;
        $deadline = $this->order->returnDeadline();

        return [
            'product' => $product !== null ? (string) $product : null,
            'productSuffix' => $product !== null ? self::accusative((string) $product) : '',
            'returnBy' => $deadline !== null ? date_text($deadline) : null,
        ];
    }

    /**
     * The Turkish accusative ending of a name ("Amber ve Sedir" → "’i",
     * "Yeşil İncir" → "’i", "Lavanta" → "’yı"); none in English.
     */
    private static function accusative(string $name): string
    {
        if (app()->getLocale() !== 'tr' || ! preg_match('/([aeıioöuü])[^aeıioöuü]*$/u', mb_strtolower($name, 'UTF-8'), $match)) {
            return '';
        }

        $vowel = ['a' => 'ı', 'ı' => 'ı', 'e' => 'i', 'i' => 'i', 'o' => 'u', 'u' => 'u', 'ö' => 'ü', 'ü' => 'ü'][$match[1]];

        return '’'.(preg_match('/[aeıioöuü]$/u', mb_strtolower($name, 'UTF-8')) ? 'y' : '').$vowel;
    }
}
