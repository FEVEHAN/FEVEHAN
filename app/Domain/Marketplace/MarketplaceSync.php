<?php

namespace App\Domain\Marketplace;

use App\Models\MarketplaceListing;
use App\Models\Product;

/**
 * Pushes the shop's stock and price to the marketplaces (decision 0151).
 * Every 15 minutes (marketplace:sync) each active listing is compared with
 * what its marketplace was last told, and only what changed goes out; a
 * refused push is kept on the listing with the reason and tried again at
 * the next run. A product that is not on sale is told as zero units.
 */
class MarketplaceSync
{
    public function __construct(private MarketplaceManager $marketplaces) {}

    /**
     * @return array{pushed: int, failed: int, skipped: int}
     */
    public function run(?string $channel = null): array
    {
        $result = ['pushed' => 0, 'failed' => 0, 'skipped' => 0];

        MarketplaceListing::query()
            ->active()
            ->when($channel !== null, fn ($query) => $query->where('channel', $channel))
            ->with('variant.product')
            ->orderBy('id')
            ->each(function (MarketplaceListing $listing) use (&$result): void {
                $result[$this->sync($listing)]++;
            });

        return $result;
    }

    /** @return 'pushed'|'failed'|'skipped' */
    public function sync(MarketplaceListing $listing, bool $force = false): string
    {
        [$stock, $price] = $this->figures($listing);

        if (! $force && $listing->last_status === 'ok' && $listing->synced_stock === $stock && $listing->synced_price === $price) {
            return 'skipped';
        }

        try {
            $this->marketplaces->gateway($listing->channel)->push($listing, $stock, $price);
        } catch (MarketplaceException $exception) {
            $listing->forceFill(['last_status' => 'failed', 'last_error' => $exception->getMessage(), 'last_synced_at' => now()])->save();

            return 'failed';
        }

        $listing->forceFill([
            'synced_stock' => $stock,
            'synced_price' => $price,
            'last_status' => 'ok',
            'last_error' => null,
            'last_synced_at' => now(),
        ])->save();

        return 'pushed';
    }

    /**
     * What the marketplace should be told: units (stock less the buffer; zero
     * when the product is not on sale) and the sale price in kuruş.
     *
     * @return array{0: int, 1: int}
     */
    public function figures(MarketplaceListing $listing): array
    {
        $variant = $listing->variant;
        $product = $variant?->product;

        if ($variant === null || ! $this->onSale($product)) {
            return [0, (int) ($listing->price_override ?? $variant?->price ?? 0)];
        }

        $units = $variant->stock === null ? (int) config('marketplace.max_stock') : max(0, (int) $variant->stock - (int) $listing->stock_buffer);

        return [min($units, (int) config('marketplace.max_stock')), (int) ($listing->price_override ?? $variant->price)];
    }

    private function onSale(?Product $product): bool
    {
        return $product !== null && Product::query()->visible()->whereKey($product->getKey())->exists();
    }
}
