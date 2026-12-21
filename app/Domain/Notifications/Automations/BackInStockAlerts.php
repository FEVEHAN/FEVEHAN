<?php

namespace App\Domain\Notifications\Automations;

use App\Domain\Notifications\AutomationSettings;
use App\Domain\Notifications\Notifier;
use App\Domain\Notifications\Push\PushMessage;
use App\Mail\BackInStock;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockAlert;
use App\Support\Localization\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Tekrar Stokta (40-automations.md): when a sold-out size (or an
 * upcoming product) can be bought again, the people waiting are told in
 * the order they signed up: first as many as there are units, the rest
 * wave_delay minutes later (or everyone at once when waves are off).
 * Not commercial (their own request). Each alert is e-mailed once, then
 * stamped notified_at.
 *
 * StockReplenished sends the first wave at once; the scan sends the later
 * waves and catches restocks no event announced (a stock edit in the
 * panel, a product launch). A wave older than a day belongs to an earlier
 * restock: the next one starts with a first wave again.
 */
class BackInStockAlerts
{
    public function __construct(
        private AutomationSettings $settings,
        private Notifier $notifier,
    ) {}

    /** StockReplenished: the first wave of the size's (and its product's) alerts. */
    public function replenished(ProductVariant $variant): int
    {
        if (! $this->settings->enabled('back_in_stock')) {
            return 0;
        }

        $variant->loadMissing('product.variants');

        if (! $this->canBeBought($variant->product, $variant)) {
            return 0;
        }

        return $this->wave(StockAlert::query()->where('product_variant_id', $variant->id), $variant->available(), firstOnly: true)
            + $this->wave($this->productAlerts($variant->product), $this->productStock($variant->product), firstOnly: true);
    }

    /** The scan: due waves of every size and product that can be bought again. */
    public function run(): int
    {
        if (! $this->settings->enabled('back_in_stock')) {
            return 0;
        }

        $sent = 0;

        $variantIds = StockAlert::query()->waiting()->whereNotNull('product_variant_id')->distinct()->pluck('product_variant_id');

        ProductVariant::query()->with('product.variants')->whereKey($variantIds)->each(function (ProductVariant $variant) use (&$sent): void {
            if ($this->canBeBought($variant->product, $variant)) {
                $sent += $this->wave(StockAlert::query()->where('product_variant_id', $variant->id), $variant->available());
            }
        });

        $productIds = StockAlert::query()->waiting()->whereNull('product_variant_id')->distinct()->pluck('product_id');

        Product::query()->with('variants')->whereKey($productIds)->each(function (Product $product) use (&$sent): void {
            if ($this->canBeBought($product)) {
                $sent += $this->wave($this->productAlerts($product), $this->productStock($product));
            }
        });

        return $sent;
    }

    /**
     * One wave of a queue of alerts (a size's, or a product's "any size").
     *
     * @param  Builder<StockAlert>  $scope
     */
    private function wave(Builder $scope, ?int $stock, bool $firstOnly = false): int
    {
        $lastWave = (clone $scope)->whereNotNull('notified_at')->max('notified_at');
        $lastWave = $lastWave !== null ? Carbon::parse($lastWave) : null;
        $waves = $this->settings->enabled('back_in_stock', 'waves');
        $delay = $this->settings->integer('back_in_stock', 'wave_delay', 60);

        $limit = match (true) {
            ! $waves => null,
            $lastWave === null, $lastWave->lessThan(now()->subDay()) => max(1, (int) ($stock ?? PHP_INT_MAX)),
            $firstOnly, $lastWave->greaterThan(now()->subMinutes($delay)) => 0,
            default => null,
        };

        if ($limit === 0) {
            return 0;
        }

        $alerts = (clone $scope)->waiting()->with(['user', 'product', 'variant'])->orderBy('id')
            ->when($limit !== null, fn (Builder $query) => $query->limit($limit))
            ->get();

        $sent = 0;

        foreach ($alerts as $alert) {
            $sent += (int) $this->notify($alert);
        }

        return $sent;
    }

    private function notify(StockAlert $alert): bool
    {
        $alert->forceFill(['notified_at' => now()])->save();

        $locale = $alert->locale ?: ($alert->user?->locale ?? (string) config('app.locale'));

        /* One channel for one event: the browser when it can be reached, otherwise the e-mail (60-web-push.md). */
        $pushed = $alert->user !== null && $this->notifier->push('back-in-stock', $alert->user, Locales::in($locale, fn (): PushMessage => new PushMessage(
            $alert->awaits_launch
                ? __(':product satışta', ['product' => $alert->product->name])
                : __(':product yeniden stokta', ['product' => $alert->product->name]),
            __('Haber vermemizi istemiştiniz.'),
            $alert->product->url,
            'back-in-stock-'.$alert->product_id,
            $locale,
        )), 'back-in-stock-push:'.$alert->id);

        if ($pushed) {
            return true;
        }

        $log = $this->notifier->send('back-in-stock', $alert->email, new BackInStock($alert), $alert->user, 'back-in-stock:'.$alert->id);

        if ($this->settings->enabled('back_in_stock', 'sms') && filled($alert->user?->phone)) {
            $this->notifier->sms('back-in-stock', $alert->user->phone, Locales::in($locale, fn (): string => Str::ascii(__($alert->awaits_launch ? ':brand: :product satışta. :url' : ':brand: :product yeniden stokta. :url', [
                'brand' => config('shop.brand'),
                'product' => $alert->product->name,
                'url' => $alert->product->url,
            ]))), $alert->user, 'back-in-stock-sms:'.$alert->id);
        }

        return Notifier::queued($log);
    }

    /** @return Builder<StockAlert> */
    private function productAlerts(Product $product): Builder
    {
        return StockAlert::query()->where('product_id', $product->id)->whereNull('product_variant_id');
    }

    /** Units of every size together (null: not counted). */
    private function productStock(Product $product): ?int
    {
        if ($product->variants->contains(fn (ProductVariant $variant): bool => $variant->stock === null)) {
            return null;
        }

        return (int) $product->variants->sum(fn (ProductVariant $variant): int => (int) $variant->available());
    }

    private function canBeBought(?Product $product, ?ProductVariant $variant = null): bool
    {
        return $product !== null
            && $product->is_purchasable
            && ($variant === null || ! $variant->is_sold_out);
    }
}
