<?php

namespace App\Mail;

use App\Enums\ReturnResolution;
use App\Mail\Concerns\DescribesReturn;
use App\Mail\Support\MailLines;
use App\Mail\Support\MailText;
use App\Models\ReturnItem;
use App\Models\ReturnRequest;
use Illuminate\Mail\Mailables\Address;

/**
 * İade onaylandı: kod ve şubeye teslim; değişimde yeni ürün şubede okutulunca çıkar. Olay: ReturnApproved.
 * Süresi dolan kodun yerine yenisi verilince de gider ($renewed). Olay: ReturnCodeRenewed.
 *
 * Design system: design-system/emails/return-label.html (75-emails.md).
 */
class ReturnLabel extends ShopMailable
{
    use DescribesReturn;

    public function __construct(public ReturnRequest $returnRequest, public bool $renewed = false)
    {
        $this->locale($returnRequest->order->locale);
    }

    public function subjectLine(): string
    {
        return __('İade Kodunuz Hazır · :number', ['number' => $this->returnRequest->number]);
    }

    public function preheader(): string
    {
        return $this->isPickup()
            ? __('Kurye ürünü adresinizden ücretsiz alacak.')
            : __('Kodu :carrier şubesinde söylemeniz yeterli.', ['carrier' => $this->carrierName()]);
    }

    public function carrierName(): string
    {
        return $this->returnCarrier($this->returnRequest);
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::returnRecipient($this->returnRequest)];
    }

    protected function data(): array
    {
        $return = $this->returnRequest;
        $exchange = $return->resolution === ReturnResolution::Exchange;
        $rows = [];

        foreach ($return->items as $item) {
            if ($item->orderItem !== null) {
                $rows[] = [__('Ürün'), $item->orderItem->name.' · '.__(':size · :count adet', [
                    'size' => MailLines::sizeLabel($item->orderItem->variant, (string) $item->orderItem->variant_name),
                    'count' => $item->quantity,
                ])];
            }
        }

        if ($exchange) {
            foreach ($return->items->filter(fn (ReturnItem $item): bool => $item->exchangeVariant !== null) as $item) {
                $rows[] = [__('Talep'), __(':product, :size ile değişim', [
                    'product' => $item->exchangeVariant->product->name,
                    'size' => MailLines::sizeLabel($item->exchangeVariant, (string) $item->exchangeVariant->name),
                ])];
            }
        } else {
            $rows[] = [__('Talep'), $return->resolution->label()];
        }

        return [
            'intro' => match (true) {
                $this->isPickup() && $this->renewed => __('İadeniz için yeni kodunuz hazır. Ürünü orijinal kutusunda ya da sağlam bir pakette hazırlayın; kurye adresinizden ücretsiz alacak.'),
                $this->isPickup() => __('İade talebinizi onayladık. Ürünü orijinal kutusunda ya da sağlam bir pakette hazırlayın; kurye adresinizden ücretsiz alacak.'),
                $this->renewed => __('İadeniz için yeni kodunuz hazır. Ürünü orijinal kutusunda ya da sağlam bir pakette, :days gün içinde herhangi bir :carrier şubesine verin; ücret ödemezsiniz.', [
                    'days' => (int) config('shop.return_code_days'),
                    'carrier' => $this->carrierName(),
                ]),
                default => __('İade talebinizi onayladık. Ürünü orijinal kutusunda ya da sağlam bir pakette, :days gün içinde herhangi bir :carrier şubesine verin; ücret ödemezsiniz.', [
                    'days' => (int) config('shop.return_code_days'),
                    'carrier' => $this->carrierName(),
                ]),
            },
            'summary' => filled($return->return_code) && $return->return_code_expires_at !== null
                ? MailText::tagged(__('<0>İade Numarası:</0> :number<1/><2>İade Kodu:</2> <3>:code</3><4/><5>Son Gönderim:</5> :date', [
                    'number' => $return->number,
                    'code' => $return->return_code,
                    'date' => date_text($return->return_code_expires_at),
                ]), ['<strong>', '<br>', '<strong>', MailText::codeTag(), '<br>', '<strong>'])
                : MailText::tagged(__('<0>İade Numarası:</0> :number', ['number' => $return->number]), ['<strong>']),
            'pickup' => $this->isPickup(),
            'hasCode' => filled($return->return_code),
            'exchange' => $exchange,
            'rows' => $rows,
            'trackUrl' => $this->returnUrl($return),
            'hasAccount' => ! $return->isFromGiftReceipt(),
        ];
    }

    private function isPickup(): bool
    {
        return $this->returnRequest->return_method === 'pickup';
    }
}
