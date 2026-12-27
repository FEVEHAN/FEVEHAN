<?php

namespace App\Observers;

use App\Domain\Catalog\StrikethroughPrice;
use App\Domain\Product\SafetySheets;
use App\Events\StockReplenished;
use App\Models\PriceHistory;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\DB;

/**
 * A size that was sold out (stock 0 or below) and now has stock again
 * announces StockReplenished: the back-in-stock alerts go out
 * (docs/30-operations/40-automations.md › Tekrar Stokta). Whoever changes
 * the stock (the panel's product form, the stock page, a return put back
 * on the shelf) saves the variant; inside a transaction the event waits
 * for the commit. A size whose stock is not counted (null: a digital gift
 * card) never sells out, so it is never replenished.
 */
class ProductVariantObserver
{
    /**
     * A price change works out the struck-through price from the history
     * (StrikethroughPrice); a save that sets compare_at_price itself (an
     * import, a fixture) is taken as it is.
     */
    public function updating(ProductVariant $variant): void
    {
        if ($variant->isDirty('price') && ! $variant->isDirty('compare_at_price')) {
            $variant->compare_at_price = StrikethroughPrice::for($variant);
        }
    }

    public function created(ProductVariant $variant): void
    {
        $this->recordPrice($variant);
    }

    /** A new price enters the history; a new code takes the size's safety data sheet along. */
    public function updated(ProductVariant $variant): void
    {
        if ($variant->wasChanged('price')) {
            $this->recordPrice($variant);
        }

        if ($variant->wasChanged('sku')) {
            SafetySheets::rename($variant->getOriginal('sku'), $variant->sku);
        }

        if (! $variant->wasChanged('stock')) {
            return;
        }

        $before = $variant->getOriginal('stock');
        $after = $variant->stock;

        if ($before !== null && (int) $before <= 0 && $after !== null && $after > 0) {
            DB::afterCommit(fn () => StockReplenished::dispatch($variant));
        }
    }

    /** The price the size has from now on, for the 10-day lookback of the next discount. */
    private function recordPrice(ProductVariant $variant): void
    {
        PriceHistory::query()->create([
            'product_variant_id' => $variant->getKey(),
            'channel' => PriceHistory::CHANNEL_WEB,
            'price' => (int) $variant->price,
            'recorded_at' => now(),
        ]);
    }
}
