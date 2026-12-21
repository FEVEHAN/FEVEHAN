<?php

namespace App\Listeners;

use App\Domain\Product\WishlistService;
use App\Models\User;
use Illuminate\Auth\Events\Login;

/**
 * What a guest saved on this device joins the account's favourites at sign
 * in (decision 0116; wishlist-empty: “hesabınızdaki favoriler bu cihaza
 * gelsin, bu cihazdakiler hesabınıza eklensin”). Found by event discovery.
 */
class MergeWishlistOnLogin
{
    public function __construct(private readonly WishlistService $wishlist) {}

    public function handle(Login $event): void
    {
        if ($event->user instanceof User) {
            $this->wishlist->mergeGuestInto($event->user);
        }
    }
}
