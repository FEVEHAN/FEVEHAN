<?php

namespace App\Domain\Analytics\Listeners;

use App\Domain\Analytics\Ga4;
use App\Events\OrderPaid;
use App\Events\ReturnRefunded;

/**
 * A paid bank transfer is a purchase and a sent refund is a refund for
 * Google Analytics (Ga4: only for a customer who consented). Never lets an
 * analytics failure touch the order.
 */
class ReportToAnalytics
{
    public function __construct(private Ga4 $ga4) {}

    public function handle(OrderPaid|ReturnRefunded $event): void
    {
        if ($event instanceof OrderPaid) {
            $this->ga4->purchase($event->order);

            return;
        }

        $this->ga4->refund($event->returnRequest);
    }
}
