<?php

namespace App\Domain\Payments;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Havale / EFT (docs/30-operations/30-payments-shipping.md): the
 * transfer discount (config shop.transfer_rate, percent of the goods)
 * and the last moment to pay: the end of the day transfer_days business
 * days after the order (Saturday and Sunday do not count). An order
 * placed on Thursday 17 December with 3 days is due Tuesday 22 December
 * 23:59.
 */
class BankTransfer
{
    public static function discount(int $amount): int
    {
        $rate = (string) config('shop.transfer_rate', 0);

        if ($amount <= 0 || BigDecimal::of($rate)->isZero()) {
            return 0;
        }

        return Money::ofMinor($amount, 'TRY')
            ->multipliedBy(BigDecimal::of($rate)->dividedBy(100, 6, RoundingMode::HalfUp), RoundingMode::HalfUp)
            ->getMinorAmount()
            ->toInt();
    }

    public static function dueAt(DateTimeInterface $placedAt, ?int $days = null): CarbonImmutable
    {
        $date = CarbonImmutable::instance($placedAt);
        $left = $days ?? (int) config('shop.transfer_days', 3);

        while ($left > 0) {
            $date = $date->addDay();

            if (! $date->isWeekend()) {
                $left--;
            }
        }

        return $date->endOfDay();
    }
}
