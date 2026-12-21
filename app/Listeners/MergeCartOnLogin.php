<?php

namespace App\Listeners;

use App\Domain\Cart\CartService;
use Illuminate\Auth\Events\Login;

/**
 * Signing in keeps what the guest put in the cart: the guest's cart joins
 * the member's at once (CartService merges equal lines within the stock;
 * the member's code, points and note win), while the guest's cart token is
 * still in the session.
 */
class MergeCartOnLogin
{
    public function __construct(private CartService $cart) {}

    public function handle(Login $event): void
    {
        $this->cart->refresh();
        $this->cart->cart();
    }
}
