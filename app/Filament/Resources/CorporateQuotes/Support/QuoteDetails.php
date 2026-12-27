<?php

namespace App\Filament\Resources\CorporateQuotes\Support;

use App\Models\CorporateQuote;

/**
 * A corporate quote's details as the panel reads them: the volume tier
 * (config shop.corporate_tiers) and the chosen products by their titles
 * on the Corporate Gifts page.
 */
final class QuoteDetails
{
    /** Product codes of the form (CorporateQuoteRequest::PRODUCTS) => the page's titles. */
    public const PRODUCTS = [
        'room_spray' => 'Oda Spreyi',
        'candle' => 'Kokulu Mum',
        'reed_diffuser' => 'Çubuklu Difüzör',
        'discovery_set' => 'Keşif Seti',
        'gift_card' => 'Hediye Kartı',
    ];

    /** “%15 indirim · 7 gün hazırlık”, or “Kademe dışı” under the smallest tier. */
    public static function tier(CorporateQuote $quote): string
    {
        $tier = $quote->tier();

        if ($tier === null) {
            return __('Kademe dışı');
        }

        return trans_choice('%:discount indirim · :days gün hazırlık', (int) $tier['days'], ['discount' => $tier['discount'], 'days' => $tier['days']]);
    }

    /**
     * The tiers as filter options: "min" => "25–49", "100" => "100+".
     *
     * @return array<string, string>
     */
    public static function tierOptions(): array
    {
        $options = [];

        foreach ((array) config('shop.corporate_tiers') as $tier) {
            $options[(string) $tier['min']] = $tier['max'] === null
                ? number_text($tier['min']).'+'
                : number_text($tier['min']).'–'.number_text($tier['max']);
        }

        return $options;
    }

    /** @return array{min: int, max: int|null}|null */
    public static function tierBounds(?string $min): ?array
    {
        foreach ((array) config('shop.corporate_tiers') as $tier) {
            if ((string) $tier['min'] === (string) $min) {
                return ['min' => (int) $tier['min'], 'max' => $tier['max'] === null ? null : (int) $tier['max']];
            }
        }

        return null;
    }

    /** @return list<string> */
    public static function products(CorporateQuote $quote): array
    {
        return array_values(array_map(
            fn (string $code): string => isset(self::PRODUCTS[$code]) ? __(self::PRODUCTS[$code]) : $code,
            array_filter((array) $quote->products, 'is_string'),
        ));
    }
}
