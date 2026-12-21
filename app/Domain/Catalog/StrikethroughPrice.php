<?php

namespace App\Domain\Catalog;

use App\Models\PriceHistory;
use App\Models\ProductVariant;
use Illuminate\Support\Carbon;

/**
 * The struck-through ("previous") price of a discount, worked out from the
 * price history, never typed (Ticari Reklam ve Haksız Ticari Uygulamalar
 * Yönetmeliği, since 1 August 2026; styleguide › Katalog › Price): the
 * lowest price the size had in the same sales channel over the 10 days
 * before the discount began.
 *
 * ProductVariantObserver calls it when a size's price changes:
 * - a cut below the price in force begins a discount: the previous price is
 *   the lowest of the last 10 days (the price just replaced included);
 * - a further change while the discount runs keeps that previous price,
 *   as long as the new price stays below it;
 * - a price back at or above the previous price ends the discount.
 */
class StrikethroughPrice
{
    public const WINDOW_DAYS = 10;

    /** The previous price (kuruş) to store for the variant's new price, null when it is not discounted. */
    public static function for(ProductVariant $variant, ?Carbon $at = null): ?int
    {
        $new = (int) $variant->price;
        $oldPrice = $variant->getOriginal('price');
        $oldCompare = $variant->getOriginal('compare_at_price');

        if ($oldPrice === null) {
            return null;
        }

        $oldPrice = (int) $oldPrice;

        if ($oldCompare !== null && (int) $oldCompare > $oldPrice) {
            return $new < (int) $oldCompare ? (int) $oldCompare : null;
        }

        if ($new >= $oldPrice) {
            return null;
        }

        $lowest = min($oldPrice, self::lowestInWindow($variant, $at ?? now()));

        return $lowest > $new ? $lowest : null;
    }

    /** The lowest price recorded in the channel within the window before $at, kuruş (PHP_INT_MAX when none). */
    public static function lowestInWindow(ProductVariant $variant, Carbon $at, string $channel = PriceHistory::CHANNEL_WEB): int
    {
        $lowest = PriceHistory::query()
            ->where('product_variant_id', $variant->getKey())
            ->where('channel', $channel)
            ->where('recorded_at', '>=', $at->copy()->subDays(self::WINDOW_DAYS))
            ->where('recorded_at', '<=', $at)
            ->min('price');

        return $lowest === null ? PHP_INT_MAX : (int) $lowest;
    }
}
