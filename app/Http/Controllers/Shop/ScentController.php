<?php

namespace App\Http\Controllers\Shop;

use App\Http\Controllers\Controller;
use App\Models\Scent;
use App\Support\Localization\Locales;
use Collator;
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
        /* In the alphabet of the page's language: “Çiçek” before “Deniz”, “Ägypten” with the A’s. */
        $collator = new Collator(Locales::collation());

        $scents = Scent::query()
            ->listed()
            ->with('scentFamily')
            ->withCount(['products' => fn ($products) => $products->visible()])
            ->get()
            ->sort(fn (Scent $a, Scent $b): int => (int) $collator->compare((string) $a->name, (string) $b->name))
            ->values();

        return view('pages.shop.scents', ['scents' => $scents]);
    }
}
