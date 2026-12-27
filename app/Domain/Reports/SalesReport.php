<?php

namespace App\Domain\Reports;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\ReturnStatus;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\OrderEvent;
use App\Models\OrderItem;
use App\Models\ReturnRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sales figures for the dashboard and the "Satış Özeti" report
 * (docs/40-blueprints/reports.md). An order counts from the moment it is
 * placed, unless it waits for its payment or was cancelled; amounts are
 * kuruş with VAT. Returns are shown on their own (by the day they were
 * refunded), so the gross figure of a past period does not change.
 */
final class SalesReport
{
    /** Order statuses that are not sales. */
    public const UNCOUNTED = [OrderStatus::PendingPayment, OrderStatus::Cancelled];

    /** @return Builder<Order> */
    public static function countedOrders(Period $period): Builder
    {
        return Order::query()
            ->whereNotIn('status', array_column(self::UNCOUNTED, 'value'))
            ->whereBetween('placed_at', [$period->from, $period->until]);
    }

    /**
     * The headline figures of a period.
     *
     * @return array{revenue: int, orders: int, average: int, units: int, discounts: int, refunds: int, net: int, customers: int}
     */
    public function summary(Period $period): array
    {
        $totals = self::countedOrders($period)
            ->toBase()
            ->selectRaw('count(*) as orders, coalesce(sum(grand_total), 0) as revenue, coalesce(sum(discount_total), 0) as discounts')
            ->first();

        $units = (int) OrderItem::query()
            ->whereIn('order_id', self::countedOrders($period)->select('id'))
            ->sum('quantity');

        $refunds = (int) ReturnRequest::query()
            ->where('status', ReturnStatus::Refunded->value)
            ->whereBetween('refunded_at', [$period->from, $period->until])
            ->sum('refund_amount');

        /* Money given back without a return; an order that is not counted has none to take off. */
        $refunds += (int) OrderEvent::query()
            ->whereBetween('happened_at', [$period->from, $period->until])
            ->whereHas('order', fn (Builder $order) => $order->whereNotIn('status', array_column(self::UNCOUNTED, 'value')))
            ->sum('refund_amount');

        $orders = (int) $totals->orders;
        $revenue = (int) $totals->revenue;

        return [
            'revenue' => $revenue,
            'orders' => $orders,
            'average' => $orders > 0 ? intdiv($revenue, $orders) : 0,
            'units' => $units,
            'discounts' => (int) $totals->discounts,
            'refunds' => $refunds,
            'net' => $revenue - $refunds,
            'customers' => User::query()
                ->where('role', UserRole::Customer->value)
                ->whereBetween('created_at', [$period->from, $period->until])
                ->count(),
        ];
    }

    /**
     * Each figure now, before, and the change in per cent (null when there was nothing before).
     *
     * @return array<string, array{current: int, previous: int, change: float|null}>
     */
    public function comparison(Period $period): array
    {
        $current = $this->summary($period);
        $previous = $this->summary($period->previous());

        $rows = [];

        foreach ($current as $key => $value) {
            $before = $previous[$key];
            $rows[$key] = [
                'current' => $value,
                'previous' => $before,
                'change' => $before !== 0 ? round(($value - $before) * 100 / abs($before), 1) : null,
            ];
        }

        return $rows;
    }

    /**
     * Revenue and orders per day, week or month, split by payment method.
     *
     * @return array<string, array{label: string, orders: int, revenue: int, methods: array<string, int>}>
     */
    public function timeline(Period $period): array
    {
        $rows = [];

        foreach ($period->buckets() as $key => $label) {
            $rows[$key] = [
                'label' => $label,
                'orders' => 0,
                'revenue' => 0,
                'methods' => array_fill_keys(array_map(fn (PaymentMethod $method): string => $method->value, PaymentMethod::cases()), 0),
            ];
        }

        $days = self::countedOrders($period)
            ->toBase()
            ->selectRaw('date(placed_at) as day, payment_method, count(*) as orders, coalesce(sum(grand_total), 0) as revenue')
            ->groupByRaw('date(placed_at), payment_method')
            ->get();

        foreach ($days as $day) {
            $key = $period->bucketOf($day->day);

            if (! isset($rows[$key])) {
                continue;
            }

            $rows[$key]['orders'] += (int) $day->orders;
            $rows[$key]['revenue'] += (int) $day->revenue;
            $rows[$key]['methods'][$day->payment_method] = ($rows[$key]['methods'][$day->payment_method] ?? 0) + (int) $day->revenue;
        }

        return $rows;
    }
}
