<?php

namespace App\Events;

use App\Models\ProductVariant;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A size's stock reached 0 (a sale, a panel edit). Automation: the team's instant low-stock-alert, when switched on (automations.low_stock.instant).
 */
class StockDepleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ProductVariant $variant,
    ) {}
}
