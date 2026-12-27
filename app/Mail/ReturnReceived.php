<?php

namespace App\Mail;

use App\Enums\ReturnResolution;
use App\Mail\Concerns\DescribesReturn;
use App\Mail\Support\MailText;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\HtmlString;

/**
 * İade ya da değişim talebi alındı; iade kodu ve son gönderim tarihi. Olay: ReturnRequested.
 *
 * Design system: design-system/emails/return-received.html (75-emails.md).
 */
class ReturnReceived extends ShopMailable
{
    use DescribesReturn;

    public function __construct(public ReturnRequest $returnRequest)
    {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('İade Talebiniz Alındı · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return __('İade kodunuz ve son gönderim tarihi.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $pickup = $return->return_method === 'pickup';

        if ($return->isFromGiftReceipt()) {
            return $this->giftReceiptData($return);
        }

        $steps = [
            __('1. Ürünü kutusuna koyun; faturayı eklemenize gerek yok.'),
            $pickup ? __('2. Kurye geldiğinde paketi teslim edin.') : __('2. Şubede iade kodunu söyleyin.'),
            $return->resolution === ReturnResolution::Exchange
                ? __('3. Paketiniz kargoya verildiği gün değişim ürününüzü gönderiyoruz.')
                : $this->refundStep($return),
        ];

        return [
            'intro' => $pickup
                ? __(':number numaralı siparişiniz için iade talebinizi aldık. Kurye ürünü adresinizden ücretsiz alacak.', ['number' => $return->order->number])
                : __(':number numaralı siparişiniz için iade talebinizi aldık. Ürünü aşağıdaki kodla en yakın :carrier şubesine ücretsiz teslim edin.', ['number' => $return->order->number, 'carrier' => $this->returnCarrier($return)]),
            'summary' => filled($return->return_code) && $return->return_code_expires_at !== null
                ? MailText::tagged(__('<0>İade Numarası:</0> :number<1/><2>İade Kodu:</2> <3>:code</3><4/><5>Son Gönderim:</5> :date', [
                    'number' => $return->number,
                    'code' => $return->return_code,
                    'date' => date_text($return->return_code_expires_at),
                ]), ['<strong>', '<br>', '<strong>', MailText::codeTag(), '<br>', '<strong>'])
                : MailText::tagged(__('<0>İade Numarası:</0> :number', ['number' => $return->number]), ['<strong>']),
            'lines' => $this->returnLines($return),
            'steps' => new HtmlString(implode('<br>', array_map(fn (string $step): string => e($step), $steps))),
            'detailUrl' => $this->returnUrl($return),
        ];
    }

    /** The last step, by where the money goes. */
    private function refundStep(ReturnRequest $return): string
    {
        $to = $this->refundDestination($return);

        return match (true) {
            $to->storeCredit > 0 => __('3. Ürün bize ulaşıp kontrol edilince bedelini hediye kartı bakiyenize ekleriz.'),
            $to->money === 0 && $to->giftCard > 0 => __('3. Ürün bize ulaşıp kontrol edilince bedelini siparişte kullandığınız hediye kartına geri yükleriz.'),
            $to->account() !== null => __('3. Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde ödemenizi yazdığınız banka hesabına göndeririz.', ['days' => self::REFUND_DAYS]),
            default => __('3. Ürün bize ulaşınca, en geç iade bildiriminizden sonraki :days gün içinde ödemenizi aldığımız yönteme iade ederiz.', ['days' => self::REFUND_DAYS]),
        };
    }

    /**
     * Started by the gift's recipient from the gift receipt: no account to
     * follow it in, no prices, the balance comes as a gift card by e-mail.
     *
     * @return array<string, mixed>
     */
    private function giftReceiptData(ReturnRequest $return): array
    {
        $steps = [
            __('1. Ürünü kutusuna koyun; faturayı eklemenize gerek yok.'),
            __('2. Şubede iade kodunu söyleyin.'),
            __('3. Ürün bize ulaşıp kontrol edildikten sonra bedelini hediye kartı olarak bu adrese göndeririz; dilediğiniz ürünü onunla alabilirsiniz.'),
        ];

        return [
            'intro' => __(':number numaralı hediye fişiyle iade talebinizi aldık. Ürünü aşağıdaki kodla en yakın :carrier şubesine ücretsiz teslim edin.', [
                'number' => $return->giftReceipt?->number,
                'carrier' => $this->returnCarrier($return),
            ]),
            'summary' => MailText::tagged(__('<0>İade Numarası:</0> :number<1/><2>İade Kodu:</2> <3>:code</3><4/><5>Son Gönderim:</5> :date', [
                'number' => $return->number,
                'code' => $return->return_code,
                'date' => date_text($return->return_code_expires_at),
            ]), ['<strong>', '<br>', '<strong>', MailText::codeTag(), '<br>', '<strong>']),
            'lines' => $this->returnLines($return),
            'steps' => new HtmlString(implode('<br>', array_map(fn (string $step): string => e($step), $steps))),
            'detailUrl' => $this->returnUrl($return),
        ];
    }
}
