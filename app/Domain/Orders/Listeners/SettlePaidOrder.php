<?php

namespace App\Domain\Orders\Listeners;

use App\Domain\Loyalty\LoyaltyService;
use App\Domain\Orders\ConfirmOrder;
use App\Domain\Orders\JarRefills;
use App\Domain\Orders\OrderStatusTransitions;
use App\Domain\Tickets\Tickets;
use App\Enums\PaymentMethod;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;

/**
 * Money arrived outside the card flow: a bank transfer marked paid
 * (OrderPaid), or cash collected at the door (OrderDelivered of a cash on
 * delivery order). The gift cards bought open and the order's points wait
 * as pending (50-loyalty.md § 3: "Ödeme alınınca"). Both steps are
 * idempotent. A paid order of gift cards and tickets only then closes by
 * itself (closeDigital, decision 0169).
 */
class SettlePaidOrder
{
    public function __construct(
        private ConfirmOrder $confirm,
        private LoyaltyService $loyalty,
        private OrderStatusTransitions $transitions,
    ) {}

    public function handle(OrderPaid|OrderDelivered $event): void
    {
        $order = $event->order;

        if ($event instanceof OrderDelivered && $order->payment_method !== PaymentMethod::CashOnDelivery) {
            return;
        }

        $this->confirm->issueGiftCards($order);
        app(Tickets::class)->issue($order);
        app(JarRefills::class)->open($order);
        $this->loyalty->earnPending($order);

        if ($event instanceof OrderPaid) {
            $this->transitions->closeDigital($order);
        }
    }
}
