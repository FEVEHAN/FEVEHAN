<?php

namespace App\Mail;

use App\Mail\Support\MailLines;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Str;

/**
 * Stok bildirimi kaydı (kampanya iletisi değil). Olay: StockAlertRegistered.
 *
 * The expected restock comes from the product's available_at, said as the
 * week of its month ("Ocak ayının ilk haftasında"); without one the
 * sentence is left out.
 *
 * Design system: design-system/emails/stock-alert-registered.html (75-emails.md).
 */
class StockAlertRegistered extends ShopMailable
{
    public function __construct(public StockAlert $stockAlert)
    {
        $this->locale($stockAlert->locale);
    }

    public function subjectLine(): string
    {
        return __($this->stockAlert->awaits_launch ? 'Satış Bildirimi: :product' : 'Stok Bildirimi: :product', ['product' => $this->stockAlert->product->name]);
    }

    public function preheader(): string
    {
        return $this->stockAlert->awaits_launch
            ? __('Satışa çıktığında size haber vereceğiz.')
            : __('Stoka girdiğinde size haber vereceğiz.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->stockAlert->email, $this->stockAlert->user?->full_name)];
    }

    protected function data(): array
    {
        $product = $this->stockAlert->product;
        $variant = $this->variant();

        return [
            'product' => $product,
            'kind' => static::kindText($product),
            'size' => (string) ($variant?->name ?? $product->size_label),
            'lines' => $variant !== null ? MailLines::fromVariant($variant) : [],
            'launch' => $this->stockAlert->awaits_launch,
            'restock' => $this->stockAlert->awaits_launch
                ? $this->launchText($product->available_at)
                : $this->restockText($product->available_at),
        ];
    }

    private function variant(): ?ProductVariant
    {
        return $this->stockAlert->variant
            ?? $this->stockAlert->product->variants->sortByDesc('is_default')->first();
    }

    /** "oda spreyi" / "room spray": the kind inside a sentence. */
    public static function kindText(Product $product): string
    {
        return app()->getLocale() === 'tr' ? tr_lower($product->kind_label) : Str::lower($product->kind_label);
    }

    private function launchText(?CarbonInterface $date): ?string
    {
        return $date === null || $date->isBefore(today()) ? null : __('Satışa çıkış tarihi: :date.', ['date' => date_text($date)]);
    }

    private function restockText(?CarbonInterface $date): ?string
    {
        if ($date === null || $date->isPast()) {
            return null;
        }

        $month = Str::before(date_text($date, 'month'), ' ');

        return match (true) {
            $date->day <= 7 => __('Yeni üretim :month ayının ilk haftasında bekleniyor.', ['month' => $month]),
            $date->day <= 14 => __('Yeni üretim :month ayının ikinci haftasında bekleniyor.', ['month' => $month]),
            $date->day <= 21 => __('Yeni üretim :month ayının üçüncü haftasında bekleniyor.', ['month' => $month]),
            default => __('Yeni üretim :month ayının son haftasında bekleniyor.', ['month' => $month]),
        };
    }
}
