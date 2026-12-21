<?php

namespace App\Domain\Reports;

use App\Models\Coupon;
use App\Models\CouponRedemption;
use Illuminate\Support\Collection;

/**
 * What the coupons cost and bring (the "Kupon Performansı" report): uses,
 * the discount given and the revenue of the orders that used each code,
 * over the counted orders of a period; reverted uses (a cancelled order)
 * are left out.
 */
final class CouponPerformanceReport
{
    /**
     * @return Collection<int, array{coupon_id: int, code: string, type: string, source: string, uses: int, customers: int, discount: int, revenue: int, average: int, cost_ratio: float}>
     */
    public function rows(Period $period, int $limit = 100): Collection
    {
        $orders = SalesReport::countedOrders($period)->select('id');

        $uses = CouponRedemption::query()
            ->whereNull('reverted_at')
            ->whereIn('order_id', $orders)
            ->toBase()
            ->selectRaw('coupon_id, count(*) as uses, count(distinct user_id) as customers, coalesce(sum(amount), 0) as discount')
            ->groupBy('coupon_id')
            ->orderByDesc('discount')
            ->limit($limit)
            ->get();

        $revenue = CouponRedemption::query()
            ->whereNull('reverted_at')
            ->whereIn('coupon_redemptions.order_id', $orders)
            ->join('orders', 'orders.id', '=', 'coupon_redemptions.order_id')
            ->toBase()
            ->selectRaw('coupon_redemptions.coupon_id, coalesce(sum(orders.grand_total), 0) as revenue')
            ->groupBy('coupon_redemptions.coupon_id')
            ->pluck('revenue', 'coupon_id');

        $coupons = Coupon::query()->whereIn('id', $uses->pluck('coupon_id'))->get()->keyBy('id');

        return $uses->map(function (object $row) use ($coupons, $revenue): array {
            $coupon = $coupons->get($row->coupon_id);
            $sales = (int) ($revenue[$row->coupon_id] ?? 0);
            $count = (int) $row->uses;
            $discount = (int) $row->discount;

            return [
                'coupon_id' => (int) $row->coupon_id,
                'code' => (string) ($coupon?->code ?? __('Yok')),
                'type' => $coupon !== null ? self::valueLabel($coupon) : __('Yok'),
                'source' => (string) ($coupon?->source?->label() ?? __('Yok')),
                'uses' => $count,
                'customers' => (int) $row->customers,
                'discount' => $discount,
                'revenue' => $sales,
                'average' => $count > 0 ? intdiv($sales, $count) : 0,
                'cost_ratio' => $sales > 0 ? round($discount * 100 / $sales, 1) : 0.0,
            ];
        })->values();
    }

    /** "%15", "250,00 TL", "Ücretsiz Kargo". */
    public static function valueLabel(Coupon $coupon): string
    {
        return match ($coupon->type->value) {
            'percent' => '%'.number_text($coupon->value),
            'amount' => money($coupon->value),
            default => $coupon->type->label(),
        };
    }
}
