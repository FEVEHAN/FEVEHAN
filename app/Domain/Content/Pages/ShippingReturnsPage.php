<?php

namespace App\Domain\Content\Pages;

use App\View\Storefront;
use Illuminate\Http\Request;

/**
 * Shipping and returns (pages_content.py › shipping_returns): the numbers
 * the page states come from config('shop'): the free shipping threshold,
 * the fee, the cash on delivery fee, the cut-off hour, the return period
 * and the carriers.
 */
class ShippingReturnsPage implements ContentPage
{
    public function __construct(private Storefront $storefront) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $free = money((int) config('shop.free_shipping'), false);
        $fee = money((int) config('shop.shipping_fee'));
        $cutoff = time_text((string) config('shop.cutoff_hour'));
        $days = (int) config('shop.return_days');
        $carriers = array_values((array) config('shop.carriers'));
        $last = array_pop($carriers);

        return [
            'free' => $free,
            'fee' => $fee,
            'codFee' => money((int) config('shop.cod_fee')),
            'cutoff' => __(':time:suffix kadar', ['time' => $cutoff, 'suffix' => tr_suffix($cutoff, 'dative')]),
            'cutoffTime' => $cutoff,
            'returnDays' => $days,
            'carriers' => $carriers === [] ? (string) $last : __(':list ve :last', ['list' => implode(', ', $carriers), 'last' => $last]),
            'hours' => $this->storefront->hours(),
            'whatsapp' => (string) config('shop.company.whatsapp'),
        ];
    }
}
