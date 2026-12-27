<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The panel's settings over the shop's defaults. config/shop.php and
 * config/loyalty.php hold the defaults; Ayarlar › Kargo ve Ödeme, Mağaza
 * and Puan Programı save settings with the same keys, and apply() lays them
 * over the configuration at boot (and before each queued job), so every
 * reader of config('shop.free_shipping'), config('shop.banks') or
 * config('loyalty.review_points') sees the panel's value.
 *
 * The settings are read in one cached query; saving any of them clears
 * the cache (AdminServiceProvider). Before the tables exist (a fresh
 * install) the defaults stay.
 */
final class ShopSettings
{
    /** Setting "shipping": free shipping threshold and fee (kuruş), carriers, same-day cut-off. */
    public const SHIPPING = 'shipping';

    /** Setting "payment": transfer discount and days, cash on delivery fee and limit. */
    public const PAYMENT = 'payment';

    /** Setting "rules": VAT, returns, review window, gift card, wrapping, label, subscription, box set, discovery, corporate and instalment tables. */
    public const RULES = 'rules';

    /** Setting "channels": social links, app store links, the newsletter sender, the security contact and team addresses. */
    public const CHANNELS = 'channels';

    /** Setting "identity": the shop's name and logo. */
    public const IDENTITY = 'identity';

    /** Setting "regional": the phone countries and the currencies shown. */
    public const REGIONAL = 'regional';

    /** Setting "checkout": the values of config/payments.php (instalments, carriers' days, regions, pick-up points, wallets). */
    public const CHECKOUT = 'checkout';

    /** Setting "checkout" => the config/payments.php keys it overrides. */
    public const PAYMENTS_KEYS = ['min_instalment', 'link_days', 'delivery_days', 'installments', 'carriers', 'wallets', 'regions', 'pickup'];

    /** Setting "company": any key of config/shop.php › company; its "en" holds the English of COMPANY_TEXTS. */
    public const COMPANY = 'company';

    /** Setting "banks": the accounts money transfers go to. */
    public const BANKS = 'banks';

    /** Company details that are sentences, so each language has its own. */
    public const COMPANY_TEXTS = ['tax', 'registry', 'capital', 'board', 'etbis'];

    /** Setting "inventory": the default low-stock threshold. */
    public const INVENTORY = 'inventory';

    /** Setting "popular_searches": the search palette's suggestions. */
    public const POPULAR_SEARCHES = 'popular_searches';

    /** Setting "loyalty": any key of config/loyalty.php; tiers by key. */
    public const LOYALTY = 'loyalty';

    /**
     * Setting "exchange_rates": the central bank's daily rate of each display currency, written by
     * `currency:rates` (ExchangeRates): {"USD": {"rate": 51.5072, "date": "2026-12-24", "fetched_at": "2026-12-24T16:00:03+03:00"}}.
     */
    public const EXCHANGE_RATES = 'exchange_rates';

    /** The cache of the settings above, cleared when one of them is saved. */
    public const CACHE_KEY = 'settings.shop-config';

    /**
     * Setting => the config/shop.php keys it overrides.
     *
     * @var array<string, list<string>>
     */
    public const SHOP_KEYS = [
        self::SHIPPING => ['free_shipping', 'shipping_fee', 'carriers', 'carrier_urls', 'cutoff_hour', 'closed_cities'],
        self::PAYMENT => ['transfer_rate', 'transfer_days', 'cod_fee', 'cod_limit'],
        self::INVENTORY => ['low_stock_threshold', 'stock_alert_in_lists'],
        self::RULES => ['vat_rate', 'pickup_hour', 'return_days', 'return_code_days', 'review_days', 'gift_card', 'gift_wrap', 'label', 'subscription', 'box_set', 'discovery', 'corporate_tiers', 'installments'],
        self::CHANNELS => ['social', 'apps', 'newsletter_from', 'security_contact', 'team_emails'],
        self::IDENTITY => ['brand', 'logo'],
        self::REGIONAL => ['phone_countries', 'phone_countries_more', 'currencies'],
    ];

    /** @var array{shop: array<string, mixed>, loyalty: array<string, mixed>}|null */
    private static ?array $defaults = null;

    /**
     * Every currency the shop knows, on or off, as the panel lists them
     * (config('shop.currencies') holds only the ones a visitor can choose:
     * on and with a rate). `rate` here is the panel's manual rate.
     *
     * @return array<string, array{label: string, name: string, active?: bool, rate?: float}>
     */
    public static function allCurrencies(): array
    {
        $stored = data_get(self::stored(), self::REGIONAL.'.currencies');

        return is_array($stored) && $stored !== [] ? $stored : (array) (self::$defaults['shop']['currencies'] ?? config('shop.currencies'));
    }

    /**
     * The currencies a visitor can choose, each with the `rate` its
     * approximate prices use (the lira one unit costs). A currency that is
     * off (Ayarlar › Marka ve Bölge) is gone from the shop, and so is one
     * without a rate: a wrong or zero price is never shown. The Turkish
     * lira cannot be turned off and has no rate.
     *
     * @param  array<string, array<string, mixed>>  $currencies
     * @param  array<string, mixed>  $fetched
     * @return array<string, array<string, mixed>>
     */
    public static function offeredCurrencies(array $currencies, array $fetched): array
    {
        $offered = [];

        foreach ($currencies as $code => $currency) {
            $currency = (array) $currency;
            $rate = $code !== 'TRY' && ($currency['active'] ?? true) !== false
                ? self::exchangeRate($currency, $fetched[$code] ?? null)
                : null;
            unset($currency['rate']);

            if ($code === 'TRY') {
                $offered[$code] = $currency;
            } elseif ($rate !== null) {
                $offered[$code] = [...$currency, 'rate' => $rate];
            }
        }

        return $offered;
    }

    /**
     * The rate in use: the panel's manual rate when one is written, else
     * the central bank's while it is fresh (config shop.exchange.max_age_days
     * since the last successful fetch); null when neither is known.
     */
    public static function exchangeRate(mixed $currency, mixed $fetched): ?float
    {
        $manual = (float) data_get($currency, 'rate', 0);

        if ($manual > 0) {
            return $manual;
        }

        $rate = (float) data_get($fetched, 'rate', 0);
        $fetchedAt = data_get($fetched, 'fetched_at');

        if ($rate <= 0 || ! is_string($fetchedAt) || $fetchedAt === '') {
            return null;
        }

        return Carbon::parse($fetchedAt)->lt(now()->subDays((int) config('shop.exchange.max_age_days', 7))) ? null : $rate;
    }

    /**
     * The stored central bank rates, fresh or not (the panel shows them).
     *
     * @return array<string, array{rate?: float, date?: string, fetched_at?: string}>
     */
    public static function fetchedRates(): array
    {
        $rates = self::stored()[self::EXCHANGE_RATES] ?? [];

        return is_array($rates) ? $rates : [];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return [...array_keys(self::SHOP_KEYS), self::CHECKOUT, self::COMPANY, self::BANKS, self::POPULAR_SEARCHES, self::LOYALTY, self::EXCHANGE_RATES];
    }

    public static function apply(): void
    {
        self::$defaults ??= [
            'shop' => array_intersect_key((array) config('shop'), array_flip([...array_merge(...array_values(self::SHOP_KEYS)), 'company', 'banks', 'popular_searches'])),
            'loyalty' => (array) config('loyalty'),
            'payments' => array_intersect_key((array) config('payments'), array_flip(self::PAYMENTS_KEYS)),
        ];

        try {
            $stored = self::stored();
        } catch (QueryException) {
            config(['shop.currencies' => self::offeredCurrencies((array) self::$defaults['shop']['currencies'], [])]);

            return;
        }

        foreach (self::SHOP_KEYS as $setting => $keys) {
            $values = is_array($stored[$setting] ?? null) ? $stored[$setting] : [];

            foreach ($keys as $key) {
                config(["shop.{$key}" => array_key_exists($key, $values) ? $values[$key] : self::$defaults['shop'][$key] ?? null]);
            }
        }

        config(['shop.currencies' => self::offeredCurrencies((array) config('shop.currencies'), (array) ($stored[self::EXCHANGE_RATES] ?? []))]);

        /* FEVEHAN's name and social accounts are fixed (hard-coded in config/shop.php). */
        config(['shop.brand' => self::$defaults['shop']['brand'] ?? 'FEVEHAN', 'shop.social' => self::$defaults['shop']['social'] ?? []]);

        $checkout = is_array($stored[self::CHECKOUT] ?? null) ? $stored[self::CHECKOUT] : [];

        foreach (self::PAYMENTS_KEYS as $key) {
            config(["payments.{$key}" => array_key_exists($key, $checkout) ? $checkout[$key] : self::$defaults['payments'][$key] ?? null]);
        }

        $company = $stored[self::COMPANY] ?? null;
        config(['shop.company' => [...(array) (self::$defaults['shop']['company'] ?? []), ...(is_array($company) ? $company : [])]]);

        $banks = $stored[self::BANKS] ?? null;
        config(['shop.banks' => is_array($banks) && $banks !== [] ? array_values($banks) : self::$defaults['shop']['banks'] ?? []]);

        $searches = $stored[self::POPULAR_SEARCHES] ?? null;
        config(['shop.popular_searches' => is_array($searches) && $searches !== [] ? array_values($searches) : self::$defaults['shop']['popular_searches'] ?? []]);

        $loyalty = $stored[self::LOYALTY] ?? null;
        config(['loyalty' => is_array($loyalty) ? self::overlayLoyalty(self::$defaults['loyalty'], $loyalty) : self::$defaults['loyalty']]);
    }

    /**
     * A default from the configuration files, before any setting.
     */
    public static function default(string $key): mixed
    {
        if (self::$defaults === null) {
            return config($key);
        }

        return data_get(self::$defaults, $key, config($key));
    }

    /** One of COMPANY_TEXTS in the page's language: the panel's English, else the translated default. */
    public static function companyText(string $key): string
    {
        $locale = app()->getLocale();
        $english = $locale === 'tr' ? null : (config("shop.company.{$locale}.{$key}") ?: config("shop.company.en.{$key}"));

        return filled($english) ? (string) $english : (string) __((string) config("shop.company.{$key}"));
    }

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The stored loyalty keys over the defaults, key by key; a list (a
     * tier's benefits) is replaced whole, never merged item by item.
     *
     * @param  array<string, mixed>  $defaults
     * @param  array<string, mixed>  $stored
     * @return array<string, mixed>
     */
    public static function overlayLoyalty(array $defaults, array $stored): array
    {
        foreach ($stored as $key => $value) {
            $defaults[$key] = is_array($value) && ! array_is_list($value) && is_array($defaults[$key] ?? null)
                ? self::overlayLoyalty($defaults[$key], $value)
                : $value;
        }

        return $defaults;
    }

    /**
     * @return array<string, mixed>
     */
    private static function stored(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => Setting::query()
            ->whereIn('key', self::keys())
            ->get()
            ->mapWithKeys(fn (Setting $setting): array => [$setting->key => $setting->value])
            ->all());
    }
}
