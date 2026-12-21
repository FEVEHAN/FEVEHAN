<?php

namespace App\Events;

use App\Models\Order;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An order's event tickets were paid for and opened. E-mail: event-tickets (to the buyer, with the codes).
 */
class EventTicketsIssued
{
    use Dispatchable, SerializesModels;

    /** @param  list<int>  $ticketIds */
    public function __construct(
        public Order $order,
        public array $ticketIds,
        /** The team sent them again (a new e-mail, not a repeat of the first). */
        public bool $resent = false,
    ) {}
}
