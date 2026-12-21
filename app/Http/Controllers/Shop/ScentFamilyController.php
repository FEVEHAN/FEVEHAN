<?php

namespace App\Http\Controllers\Shop;

use App\Enums\SortOption;
use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ScentFamily;
use App\Support\Localization\Locales;
use App\View\Storefront;
use Illuminate\Contracts\View\View;

/**
 * Scent families: all of them (/kokular/) and one family's page at
 * the root (/odunsu/, resolved by SlugController) with its products from
 * every category.
 */
final class ScentFamilyController extends Controller
{
    public function index(Storefront $storefront): View
    {
        return view('pages.shop.scent-families', ['families' => $storefront->families()]);
    }

    public function show(ScentFamily $family): View
    {
        Locales::setAlternates(Locales::alternatesFor($family));

        return view('pages.shop.scent-family', [
            'family' => $family,
            'products' => Product::query()->visible()->withCardData()->whereBelongsTo($family)->sorted(SortOption::Featured)->get(),
        ]);
    }
}
