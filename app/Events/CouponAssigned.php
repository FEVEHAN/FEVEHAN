<?php

namespace App\Events;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A personal coupon was given to a customer. E-mail: coupon-assigned (only with marketing consent).
 */
class CouponAssigned
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public Coupon $coupon,
        public User $user,
    ) {}
}
