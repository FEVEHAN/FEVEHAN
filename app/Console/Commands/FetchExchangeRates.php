<?php

namespace App\Console\Commands;

use App\Domain\Settings\ExchangeRates;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Twice a day (decision 0065: “kur günlük”): the central bank's selling
 * rates of the display currencies into the setting "exchange_rates". A
 * failed run keeps the stored rates; after shop.exchange.max_age_days
 * without a successful run the currencies without a manual rate leave the
 * language and currency dialog until the next one.
 */
#[Signature('currency:rates')]
#[Description('Fetch the daily exchange rates of the display currencies')]
class FetchExchangeRates extends Command
{
    public function handle(ExchangeRates $rates): int
    {
        try {
            $fresh = $rates->refresh();
        } catch (RuntimeException $exception) {
            Log::warning('currency:rates failed', ['message' => $exception->getMessage()]);
            $this->components->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($fresh === []) {
            $this->components->warn('No rate found for the display currencies.');

            return self::SUCCESS;
        }

        foreach ($fresh as $code => $rate) {
            $this->components->info("1 {$code} = {$rate['rate']} TRY ({$rate['date']}).");
        }

        return self::SUCCESS;
    }
}
