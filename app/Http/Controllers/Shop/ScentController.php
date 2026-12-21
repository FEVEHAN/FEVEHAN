<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Scent;
use Illuminate\Contracts\View\View;

/**
 * All scent collections (/koku-koleksiyonlari/): one tile per listed
 * collection (Scent::scopeListed). With none the page says so and stays open,
 * indexable and in the sitemap.
 */
final class ScentController extends Controller
{
    public function __invoke(): View
    {
        $scents = Scent::query()
            ->listed()
            ->with('scentFamily')
            ->withCount(['products' => fn ($products) => $products->visible()])
            ->get()
            ->sortBy(fn (Scent $scent): string => (string) $scent->name)
            ->values();

        return view('pages.shop.scents', ['scents' => $scents]);
    }
}
