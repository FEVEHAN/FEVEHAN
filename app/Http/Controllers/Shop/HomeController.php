<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Catalog\HomeShowcase;
use App\View\Storefront;
use Illuminate\View\View;

/**
 * Home page (design-system/src/pages_shop.py › home; decisions 0133–0135):
 * the hero slides, the categories, the best sellers, the scent families,
 * the gift band, the new arrivals, the shop's promises and the latest
 * guides; Organization and WebSite (with its search address) as JSON-LD.
 */
class HomeController
{
    public function __invoke(HomeShowcase $showcase, Storefront $storefront): View
    {
        return view('pages.shop.home', [
            'slides' => $showcase->slides(),
            'categories' => $storefront->categories(),
            'bestSellers' => $showcase->bestSellers(),
            'families' => $storefront->families(),
            'newArrivals' => $showcase->newArrivals(),
            'articles' => $showcase->articles(),
        ]);
    }
}
