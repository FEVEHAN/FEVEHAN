<?php

namespace App\Domain\Orders\Listeners;

use App\Domain\Orders\GiftReceipts;
use App\Events\OrderDelivered;
use App\Events\OrderPaid;

/**
 * The gift receipt outside the card flow: a bank transfer marked paid
 * (OrderPaid) opens it; the delivery (OrderDelivered) starts the
 * recipient's days. A card order's receipt is opened by
 * ConfirmOrder::paid, a cash on delivery order's by ConfirmOrder::placed.
 * Both steps are idempotent.
 */
class IssueGiftReceipt
{
    public function __construct(private GiftReceipts $receipts) {}

    public function handle(OrderPaid|OrderDelivered $event): void
    {
        if ($event instanceof OrderDelivered) {
            $this->receipts->startWindow($event->order);

            return;
        }

        $this->receipts->issue($event->order);
    }
}
