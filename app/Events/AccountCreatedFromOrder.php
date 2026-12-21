<?php

namespace App\Events;

use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * An account was opened with an order (decision 0106). E-mail: activate-account.
 */
class AccountCreatedFromOrder
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public User $user,
        public Order $order,
    ) {}
}
