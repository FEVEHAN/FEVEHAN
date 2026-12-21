<?php

namespace App\Domain\Payments;

use App\Models\Product;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;

/**
 * Card instalments (config/payments.php › installments): each count's
 * interest as a percent of the amount (Vade Farkı); 2 and 3 instalments
 * cost the single payment's price. A plan is offered only when each
 * instalment is at least min_instalment (Tek Çekim always) and the count is
 * within the cap of the products in the cart (Product::max_installments). Kuruş.
 */
class Installments
{
    /**
     * The plans for an amount, as <x-checkout.payment :installments> wants them.
     *
     * @return list<array{count: int, total: int}>
     */
    public static function plans(int $amount, ?int $cap = null): array
    {
        $plans = [];

        foreach (self::rates() as $count => $rate) {
            if (self::allows($amount, $count, $cap)) {
                $plans[] = ['count' => $count, 'total' => $amount + self::interest($amount, $count)];
            }
        }

        return $plans;
    }

    public static function allows(int $amount, int $count, ?int $cap = null): bool
    {
        if ($count === 1) {
            return true;
        }

        if ($cap !== null && $count > $cap) {
            return false;
        }

        return array_key_exists($count, self::rates()) && intdiv($amount, $count) >= (int) config('payments.min_instalment', 10000);
    }

    /**
     * The most instalments the products allow (products.max_installments;
     * the lowest of them), null when none of them sets a limit.
     *
     * @param  iterable<int>  $productIds
     */
    public static function cap(iterable $productIds): ?int
    {
        $ids = collect($productIds)->unique()->values()->all();

        if ($ids === []) {
            return null;
        }

        $cap = Product::query()->whereIn('id', $ids)->whereNotNull('max_installments')->min('max_installments');

        return $cap === null ? null : max(1, (int) $cap);
    }

    /** The interest on an amount paid in count instalments, half up. */
    public static function interest(int $amount, int $count): int
    {
        $rate = self::rates()[$count] ?? '0';

        if ($amount <= 0 || BigDecimal::of($rate)->isZero()) {
            return 0;
        }

        return Money::ofMinor($amount, 'TRY')
            ->multipliedBy(BigDecimal::of($rate)->dividedBy(100, 6, RoundingMode::HalfUp), RoundingMode::HalfUp)
            ->getMinorAmount()
            ->toInt();
    }

    /** @return array<int, string> count => percent */
    private static function rates(): array
    {
        $rates = [];

        foreach ((array) config('payments.installments', [1 => '0']) as $count => $rate) {
            $rates[(int) $count] = (string) $rate;
        }

        $rates[1] = '0';
        ksort($rates);

        return $rates;
    }
}
