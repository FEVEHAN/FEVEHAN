<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Points became available (docs/30-operations/50-loyalty.md). E-mail: points-earned.
 */
class PointsEarned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public int $points,
        public ?Order $order = null,
    ) {}
}
