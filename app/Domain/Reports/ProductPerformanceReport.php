<?php

namespace App\Domain\Reports;

use App\Enums\ProductStatus;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * Which products sell (the "Ürün Performansı" report and the dashboard's
 * best sellers): units, orders, revenue and its share, units returned and
 * the return rate, over the counted orders of a period.
 */
final class ProductPerformanceReport
{
    /**
     * @return Collection<int, array{product_id: int|null, name: string, units: int, orders: int, revenue: int, share: float, returned: int, return_rate: float}>
     */
    public function rows(Period $period, int $limit = 50): Collection
    {
        $lines = OrderItem::query()
            ->whereIn('order_id', SalesReport::countedOrders($period)->select('id'))
            ->where('quantity', '>', 0)
            ->toBase()
            ->selectRaw('product_id, sum(quantity) as units, count(distinct order_id) as orders, coalesce(sum(line_total), 0) as revenue, coalesce(sum(returned_quantity), 0) as returned, max(id) as last_line')
            ->groupBy('product_id')
            ->orderByDesc('revenue')
            ->limit($limit)
            ->get();

        $total = (int) OrderItem::query()
            ->whereIn('order_id', SalesReport::countedOrders($period)->select('id'))
            ->sum('line_total');

        $products = Product::query()
            ->whereIn('id', $lines->pluck('product_id')->filter())
            ->get(['id', 'name'])
            ->keyBy('id');

        $fallbacks = OrderItem::query()
            ->whereIn('id', $lines->pluck('last_line'))
            ->get(['id', 'name'])
            ->keyBy('id');

        return $lines->map(function (object $line) use ($products, $fallbacks, $total): array {
            $units = (int) $line->units;
            $revenue = (int) $line->revenue;

            return [
                'product_id' => $line->product_id !== null ? (int) $line->product_id : null,
                'name' => (string) ($products->get($line->product_id)?->name ?? $fallbacks->get($line->last_line)?->name ?? __('Silinmiş ürün')),
                'units' => $units,
                'orders' => (int) $line->orders,
                'revenue' => $revenue,
                'share' => $total > 0 ? round($revenue * 100 / $total, 1) : 0.0,
                'returned' => (int) $line->returned,
                'return_rate' => $units > 0 ? round((int) $line->returned * 100 / $units, 1) : 0.0,
            ];
        })->values();
    }

    /**
     * Variants at or under their low-stock line (sold-out ones first), for the dashboard.
     *
     * @return Collection<int, ProductVariant>
     */
    public function lowStock(int $limit = 10): Collection
    {
        return ProductVariant::query()
            ->with('product:id,name,status')
            ->whereHas('product', fn ($query) => $query->where('status', ProductStatus::Active->value))
            ->whereNotNull('stock')
            ->whereRaw('stock <= coalesce(low_stock_threshold, ?)', [(int) config('shop.low_stock_threshold')])
            ->orderBy('stock')
            ->limit($limit)
            ->get();
    }
}
