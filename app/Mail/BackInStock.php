<?php

namespace App\Mail;

use App\Models\ProductVariant;
use App\Models\StockAlert;
use Illuminate\Mail\Mailables\Address;

/**
 * Yeniden stokta (tek seferlik, stok bildirimi isteyene). Otomasyon: BackInStockAlerts.
 *
 * Design system: design-system/emails/back-in-stock.html (75-emails.md).
 */
class BackInStock extends ShopMailable
{
    public function __construct(public StockAlert $stockAlert)
    {
        $this->locale($stockAlert->locale);
    }

    public function subjectLine(): string
    {
        return __($this->stockAlert->awaits_launch ? ':product Satışta' : ':product Yeniden Stokta', ['product' => $this->stockAlert->product->name]);
    }

    public function preheader(): string
    {
        return $this->stockAlert->awaits_launch
            ? __('Haber vermemizi istediğiniz ürün satışa çıktı.')
            : __('Haber vermemizi istediğiniz ürün stokta.');
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [static::address($this->stockAlert->email, $this->stockAlert->user?->full_name)];
    }

    protected function data(): array
    {
        $product = $this->stockAlert->product;
        $variant = $this->stockAlert->variant ?? $product->variants->sortByDesc('is_default')->first();

        return [
            'product' => $product,
            'launch' => $this->stockAlert->awaits_launch,
            'kind' => StockAlertRegistered::kindText($product),
            'size' => (string) ($variant?->name ?? $product->size_label),
            'price' => $variant instanceof ProductVariant ? money($variant->price) : null,
        ];
    }
}
