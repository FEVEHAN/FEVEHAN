<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order was cancelled. reason: a code of OrderStatusTransitions::CANCEL_REASONS.
 * E-mail: order-cancelled, or transfer-cancelled when the transfer never came.
 */
class OrderCancelled
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Order $order,
        public string $reason = 'store',
        /** @var array{money: int, gift_card: int, kept: int}|null what went back to the payments and the gift card, and the price of a spent gift card that stayed */
        public ?array $refund = null,
    ) {}
}
