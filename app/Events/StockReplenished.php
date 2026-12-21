<?php

namespace App\Events;

use App\Models\ProductVariant;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A sold-out variant is in stock again. Automation: back-in-stock (first as many people as there are items, the rest an hour later).
 */
class StockReplenished
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public ProductVariant $variant,
    ) {}
}
