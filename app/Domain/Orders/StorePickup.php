<?php

namespace App\Domain\Orders;

use App\Domain\Content\Pages\StockistsPage;

/**
 * Mağazadan Teslim: an order collected at one of the shops of the
 * stockists setting. Only the shops the panel marks “Sipariş teslim eder”
 * (pickup) are offered; with none marked the choice is not shown anywhere.
 * A shop's key is its city's key and its Turkish name, so it is the same
 * in both languages (orders.pickup_point, the shop's own page).
 */
final class StorePickup
{
    /** orders.shipping_method, orders.carrier and shipments.carrier of such an order. */
    public const METHOD = 'store';

    /** Letters and digits that cannot be mistaken for one another when read out. */
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    /**
     * The shops an order can be collected at, in the panel's order.
     *
     * @return list<array<string, mixed>>
     */
    public static function shops(): array
    {
        return array_values(array_filter(StockistsPage::shops(), fn (array $shop): bool => $shop['pickup']));
    }

    /** @return array<string, string> key => “Moda Konsept Mağaza · İstanbul” */
    public static function options(): array
    {
        return array_column(array_map(fn (array $shop): array => [$shop['key'], $shop['name'].' · '.$shop['city']], self::shops()), 1, 0);
    }

    /**
     * The shop of an order; a shop no longer marked (or listed) is still
     * found while the setting has it.
     *
     * @return array<string, mixed>|null
     */
    public static function find(?string $key): ?array
    {
        return collect(StockistsPage::shops())->firstWhere('key', $key);
    }

    /** The code the customer shows at the shop: six characters. */
    public static function code(): string
    {
        $code = '';

        for ($i = 0; $i < 6; $i++) {
            $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
        }

        return $code;
    }

    /** Days the shop keeps a ready order. */
    public static function holdDays(): int
    {
        return (int) config('payments.pickup.hold_days', 7);
    }
}
