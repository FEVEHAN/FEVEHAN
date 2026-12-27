<?php

namespace App\Mail;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Mail\Mailables\Address;

/**
 * Ekip: kritik stok özeti, her gün 09:00, yalnız eşiğin altında ürün varsa. Otomasyon: zamanlanmış görev.
 *
 * Design system: design-system/emails/low-stock-alert.html (75-emails.md).
 */
class LowStockAlert extends ShopMailable
{
    public function __construct(
        public Collection $variants,
        public array $recipientEmails = [],
    ) {
        $this->locale(config('app.locale'));
    }

    public function subjectLine(): string
    {
        return trans_choice('Kritik Stok: :count Ürün', $this->variants->count(), ['count' => $this->variants->count()]);
    }

    public function preheader(): string
    {
        return $this->variants->map(fn ($variant): string => (string) $variant->product->name)->unique()->implode(', ').'.';
    }

    /**
     * The team: the addresses given (Ayarlar › Otomasyonlar), else every admin.
     *
     * @return array<int, Address>
     */
    protected function teamRecipients(): array
    {
        $emails = $this->recipientEmails !== [] ? $this->recipientEmails : User::query()->admins()->pluck('email')->all();

        return array_map(fn (string $email): Address => static::address($email), $emails);
    }

    /** Days of sales the sell-out estimate reads. */
    public const SALES_WINDOW_DAYS = 14;

    protected function data(): array
    {
        $since = now()->subDays(self::SALES_WINDOW_DAYS);
        $ids = $this->variants->modelKeys();

        /** @var array<int, int> $sold units sold per variant in the window */
        $sold = OrderItem::query()
            ->whereIn('product_variant_id', $ids)
            ->whereHas('order', fn (Builder $query) => $query
                ->whereNotIn('status', [OrderStatus::Cancelled])
                ->where('placed_at', '>=', $since))
            ->groupBy('product_variant_id')
            ->selectRaw('product_variant_id, sum(quantity) as units')
            ->pluck('units', 'product_variant_id')
            ->map(fn (mixed $units): int => (int) $units)
            ->all();

        $rows = [];
        $soldOut = [];

        foreach ($this->variants as $variant) {
            $stock = max(0, (int) $variant->stock);
            $rows[] = [
                'name' => (string) $variant->product->name,
                'size' => isset(ProductVariant::SIZE_NAMES[$variant->size_code])
                    ? __(ProductVariant::SIZE_NAMES[$variant->size_code]).' '.$variant->name
                    : (string) $variant->name,
                'sku' => (string) $variant->sku,
                'stock' => $stock,
                'threshold' => $variant->low_stock_threshold ?? (int) config('shop.low_stock_threshold'),
                'sellOut' => $this->sellOut($stock, $sold[$variant->getKey()] ?? 0),
            ];

            if ($stock === 0) {
                $soldOut[] = [
                    'name' => (string) $variant->product->name,
                    'waiting' => StockAlert::query()->waiting()
                        ->where(fn (Builder $query) => $query
                            ->where('product_variant_id', $variant->getKey())
                            ->orWhere(fn (Builder $query) => $query->whereNull('product_variant_id')->where('product_id', $variant->product_id)))
                        ->count(),
                ];
            }
        }

        return ['rows' => $rows, 'soldOut' => $soldOut, 'windowDays' => self::SALES_WINDOW_DAYS];
    }

    /** "~4 gün" at the last weeks' pace, "Tükendi" at zero, a dash without sales. */
    private function sellOut(int $stock, int $sold): string
    {
        if ($stock === 0) {
            return __('Tükendi');
        }

        if ($sold === 0) {
            return __('Yok');
        }

        return trans_choice('~:count gün', max(1, (int) round($stock / ($sold / self::SALES_WINDOW_DAYS))));
    }

    public function isForTeam(): bool
    {
        return true;
    }

    /** @return array<int, Address> */
    protected function recipients(): array
    {
        return [...$this->teamRecipients()];
    }
}
