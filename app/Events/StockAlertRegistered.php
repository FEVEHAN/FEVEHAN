<?php

namespace App\Events;

use App\Models\StockAlert;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A back-in-stock alert was registered. E-mail: stock-alert-registered.
 */
class StockAlertRegistered
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public StockAlert $stockAlert,
    ) {}
}
