<?php

namespace App\Support;

/**
 * The display currency (decision 0065): prices are kept, charged and
 * invoiced in Turkish lira; a visitor who chose USD or EUR sees the
 * approximate amount beside the lira price. config('shop.currencies')
 * holds the currencies that are on AND have a rate (ShopSettings::apply():
 * the panel's manual rate, else the central bank's daily rate), each with
 * its `rate`: the lira one unit costs.
 *
 * Where it applies: the price component, product cards, the product page,
 * quick view, compare, bundles, the cart and its drawer. Where it never
 * applies: checkout, orders, invoices, e-mails, the panel, structured
 * data, feeds and analytics; they never call approx().
 */
final class Currency
{
    /** The currency prices are kept and charged in. */
    public const BASE = 'TRY';

    /** The cookie that keeps the choice between visits (a year). */
    public const COOKIE = 'currency';

    public const COOKIE_MINUTES = 60 * 24 * 365;

    /**
     * The visitor's currency: the session's, else the cookie's, when it is
     * still offered; Turkish lira otherwise (never chosen, switched off in
     * the panel since, or left without a rate).
     */
    public static function chosen(): string
    {
        $request = request();
        $currency = $request->hasSession() ? $request->session()->get('currency') : null;
        $currency ??= $request->cookie(self::COOKIE);

        return is_string($currency) && self::offered($currency) ? $currency : self::BASE;
    }

    /** Whether the visitor can choose the currency now. */
    public static function offered(string $code): bool
    {
        return $code === self::BASE || self::rate($code) !== null;
    }

    /** The lira one unit of the currency costs; null when unknown or the currency is off. */
    public static function rate(string $code): ?float
    {
        $rate = (float) config("shop.currencies.{$code}.rate", 0);

        return $code !== self::BASE && $rate > 0 ? $rate : null;
    }

    /** The currency approximate amounts are shown in; null while the visitor reads prices in lira. */
    public static function display(): ?string
    {
        $currency = self::chosen();

        return $currency === self::BASE ? null : $currency;
    }

    /** An amount in kuruş as the display currency's amount, two decimals; null in lira. */
    public static function convert(int $minor, ?string $code = null): ?float
    {
        $code ??= self::display();
        $rate = $code === null ? null : self::rate($code);

        return $rate === null ? null : round($minor / 100 / $rate, 2);
    }

    /** "≈ USD 35.20" / "≈ 35,20 USD" for an amount in kuruş; null while the visitor reads prices in lira. */
    public static function approx(int $minor, ?string $locale = null): ?string
    {
        $code = self::display();
        $value = self::convert($minor, $code);

        return $code === null || $value === null ? null : Format::approx($value, $code, $locale);
    }
}
