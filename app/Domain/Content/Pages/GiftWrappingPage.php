<?php

namespace App\Domain\Content\Pages;

use App\View\Storefront;
use Illuminate\Http\Request;

/**
 * Gift wrapping (design-system/src/pages_promo.py › gift_wrapping; decision
 * 0096): the wooden box price, the note card length and the gift receipt's
 * exchange days from config('shop.gift_wrap'); the season's last order day
 * from the storefront (Setting `season`), as the announcement reads it and
 * only while that day is ahead.
 */
class GiftWrappingPage implements ContentPage
{
    public function __construct(private readonly Storefront $storefront) {}

    /**
     * @return array{boxPrice: int, noteChars: int, exchangeDays: int, seasonAnswer: string, giftCardUrl: string}
     */
    public function data(Request $request): array
    {
        $wrap = (array) config('shop.gift_wrap');

        return [
            'boxPrice' => (int) $wrap['box_price'],
            'noteChars' => (int) $wrap['note_chars'],
            'exchangeDays' => (int) $wrap['exchange_days'],
            'seasonAnswer' => $this->seasonAnswer(),
            'giftCardUrl' => $this->storefront->giftCard()?->url ?? route('gift-guide'),
        ];
    }

    /**
     * Whether the delivery day can be chosen: at checkout, with the gift
     * wrap (x-checkout.shipping › delivery_day); while the season's last
     * order day is ahead also “Yılbaşı döneminde 22 Aralık’a kadar verilen
     * siparişler yılbaşından önce teslim edilir.”
     */
    private function seasonAnswer(): string
    {
        $answer = __('Evet. Ödeme adımında hediye paketini seçince teslim gününü de belirlersiniz; paketi o güne göre kargoya veririz.');
        $season = $this->storefront->season();

        if (! $season['open']) {
            return $answer;
        }

        $day = date_text($season['last_order'], 'day');

        return $answer.' '.__(':season döneminde :date kadar verilen siparişler :until önce teslim edilir.', [
            'season' => $season['name'],
            'date' => $day.tr_suffix($day, 'dative'),
            'until' => $this->ablative($season['name']),
        ]);
    }

    /**
     * The season's name as “… önce” needs it: “yılbaşından”, “Anneler
     * Günü’nden”, “Ramazan’dan”; in English the name itself.
     */
    private function ablative(string $name): string
    {
        if (app()->getLocale() !== 'tr') {
            return $name;
        }

        if (tr_lower($name) === 'yılbaşı') {
            return 'yılbaşından';
        }

        $suffix = tr_suffix($name, 'ablative');

        if (preg_match('/\s\S*[^aeıioöuü\s][ıiuü]$/u', $name) === 1) {
            return $name.'’nd'.mb_substr($suffix, -2);
        }

        return $name.$suffix;
    }
}
