<?php

namespace App\View\Composers;

use App\View\Storefront;
use Illuminate\View\View;

/**
 * Hands the shell its shared data (categories, mega menu best sellers, cart
 * and wishlist counts, the customer, the season, the announcement) as
 * $storefront: one request-scoped instance, so the many shell parts query
 * each thing once. Bound to the store and checkout layouts and every
 * shell part (App\Providers\ViewServiceProvider).
 */
class StorefrontComposer
{
    public function __construct(private readonly Storefront $storefront) {}

    public function compose(View $view): void
    {
        $view->with('storefront', $this->storefront);
    }
}
