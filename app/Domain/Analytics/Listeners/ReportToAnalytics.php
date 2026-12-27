<?php

namespace App\Domain\Analytics\Listeners;

use App\Domain\Analytics\Ga4;
use App\Events\OrderCancelled;
use App\Events\OrderPaid;
use App\Events\OrderUpdated;
use App\Events\ReturnRefunded;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;

/**
 * What Google Analytics hears from the server (Ga4): a paid bank transfer
 * is a purchase; a finished return, a cancelled order, a cancelled part of
 * one and money given back by hand are refunds. Queued: nobody waits for
 * Google while an order is cancelled.
 */
class ReportToAnalytics implements ShouldQueueAfterCommit
{
    public function __construct(private Ga4 $ga4) {}

    /** No job for an order whose customer did not consent. */
    public function shouldQueue(OrderPaid|OrderCancelled|OrderUpdated|ReturnRefunded $event): bool
    {
        return Ga4::follows($event instanceof ReturnRefunded ? $event->returnRequest->order : $event->order);
    }

    public function handle(OrderPaid|OrderCancelled|OrderUpdated|ReturnRefunded $event): void
    {
        match (true) {
            $event instanceof OrderPaid => $this->ga4->purchase($event->order),
            $event instanceof OrderCancelled => $this->ga4->cancellation($event->order),
            $event instanceof ReturnRefunded => $this->ga4->refund($event->returnRequest),
            default => $this->ga4->change($event->order, $event->changes),
        };
    }
}
