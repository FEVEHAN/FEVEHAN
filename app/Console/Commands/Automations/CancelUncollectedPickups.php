<?php

namespace App\Console\Commands\Automations;

use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Orders\StorePickup;
use App\Enums\OrderStatus;
use App\Models\Order;
use DomainException;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Mağazadan Teslim (30-payments-shipping.md, decision 0148), hourly: an
 * order that waited at its shop past the hold days (StorePickup::holdDays
 * from the day it was ready; the last day, as store-pickup-ready names
 * it, is the customer's to the end) is cancelled through
 * OrderStatusTransitions::cancel: the stock comes back, the coupon, the
 * gift card and the points are reverted and the payment is refunded in
 * full (OrderCancelled → e-mail order-cancelled).
 */
#[Signature('automations:expire-pickups')]
#[Description('Cancel store pickup orders nobody collected within the hold days and refund them')]
class CancelUncollectedPickups extends Command
{
    /** The reason kept on the order and its timeline. */
    public const NOTE = 'Mağazadan teslim süresi doldu.';

    public function handle(OrderStatusTransitions $transitions): int
    {
        $cancelled = 0;

        Order::query()
            ->where('shipping_method', StorePickup::METHOD)
            ->where('status', OrderStatus::Shipped)
            ->whereNotNull('shipped_at')
            ->where('shipped_at', '<', now()->subDays(StorePickup::holdDays())->startOfDay())
            ->chunkById(50, function ($orders) use ($transitions, &$cancelled): void {
                foreach ($orders as $order) {
                    try {
                        $transitions->cancel($order, 'pickup_expired', self::NOTE);
                        $cancelled++;
                    } catch (DomainException $exception) {
                        $this->components->warn("{$order->number}: {$exception->getMessage()}");
                    }
                }
            });

        $this->components->info("Uncollected pickups: {$cancelled} orders cancelled.");

        return self::SUCCESS;
    }
}
