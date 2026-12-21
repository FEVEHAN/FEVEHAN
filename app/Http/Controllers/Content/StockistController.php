<?php

namespace App\Http\Controllers\Content;

use App\Domain\Content\Pages\StockistsPage;
use App\Domain\Orders\StorePickup;
use App\Http\Controllers\Controller;
use App\Support\Localization\Locales;
use Illuminate\View\View;

/**
 * One shop of the stockists setting (pages_services.py › stockist): the
 * address, hours, directions and phone; how to collect an order there when
 * the shop hands orders over; the other shops.
 */
class StockistController extends Controller
{
    public function show(string $shop): View
    {
        $shops = collect(StockistsPage::shops());
        $found = $shops->firstWhere('key', $shop);

        abort_if($found === null, 404);

        Locales::setAlternates(collect(Locales::all())->mapWithKeys(fn (string $code): array => [$code => Locales::in($code, fn (): string => StockistsPage::url($shop))])->all());

        return view('pages.content.stockist', [
            'shop' => $found,
            'others' => $shops->reject(fn (array $other): bool => $other['key'] === $shop)->values(),
            'holdDays' => StorePickup::holdDays(),
        ]);
    }
}
