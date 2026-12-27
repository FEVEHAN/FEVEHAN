<?php

namespace App\Domain\Settings;

use App\Models\Setting;
use App\Support\Currency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * The daily rates of the display currencies (decision 0065: “kur
 * günlük”). The source is the Turkish central bank's public daily table
 * (config shop.exchange.source, no key): the selling rate (ForexSelling)
 * of one unit in Turkish lira. refresh() stores them in the setting
 * "exchange_rates" with the table's date and the time of the fetch; a
 * currency the table does not list keeps what it had. ShopSettings::apply()
 * reads them; the panel's manual rate goes before them.
 */
final class ExchangeRates
{
    /**
     * Fetches and stores the rate of every currency the shop knows, on or
     * off (so turning one on needs no wait).
     *
     * @return array<string, array{rate: float, date: string, fetched_at: string}> the rates stored now
     *
     * @throws RuntimeException when the table cannot be read; the stored rates stay
     */
    public function refresh(): array
    {
        $codes = array_values(array_diff(array_map('strval', array_keys(ShopSettings::allCurrencies())), [Currency::BASE]));

        if ($codes === []) {
            return [];
        }

        $fresh = $this->fetch($codes);

        if ($fresh !== []) {
            Setting::put(ShopSettings::EXCHANGE_RATES, [...ShopSettings::fetchedRates(), ...$fresh]);
            ShopSettings::forget();
            ShopSettings::apply();
        }

        return $fresh;
    }

    /**
     * The table's rates of the given currencies.
     *
     * @param  list<string>  $codes
     * @return array<string, array{rate: float, date: string, fetched_at: string}>
     *
     * @throws RuntimeException
     */
    public function fetch(array $codes): array
    {
        try {
            $response = Http::timeout(15)->connectTimeout(10)->retry(2, 500, throw: false)->get((string) config('shop.exchange.source'));
        } catch (Throwable $exception) {
            throw new RuntimeException('The exchange rate table could not be reached: '.$exception->getMessage(), previous: $exception);
        }

        if (! $response->successful()) {
            throw new RuntimeException('The exchange rate table answered '.$response->status().'.');
        }

        return $this->parse($response->body(), $codes);
    }

    /**
     * Reads the table: <Tarih_Date Tarih="24.12.2026"><Currency CurrencyCode="USD">
     * <Unit>1</Unit><ForexSelling>51.5072</ForexSelling>…
     *
     * @param  list<string>  $codes
     * @return array<string, array{rate: float, date: string, fetched_at: string}>
     *
     * @throws RuntimeException
     */
    public function parse(string $xml, array $codes): array
    {
        $previous = libxml_use_internal_errors(true);
        $table = simplexml_load_string($xml, options: LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($table === false || ! isset($table->Currency)) {
            throw new RuntimeException('The exchange rate table could not be read.');
        }

        try {
            $date = Carbon::createFromFormat('d.m.Y', (string) $table['Tarih'])->toDateString();
        } catch (Throwable) {
            $date = now()->toDateString();
        }

        $rates = [];

        foreach ($table->Currency as $row) {
            $code = (string) $row['CurrencyCode'];
            $unit = (float) $row->Unit;
            $selling = (float) $row->ForexSelling;

            if (in_array($code, $codes, true) && $unit > 0 && $selling > 0) {
                $rates[$code] = ['rate' => round($selling / $unit, 6), 'date' => $date, 'fetched_at' => now()->toIso8601String()];
            }
        }

        return $rates;
    }
}
