<?php

namespace App\Domain\Content\Pages;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;

/**
 * The points programme, public page (design-system/src/pages_services.py ›
 * loyalty_program; decision 0099). Every number comes from config/loyalty.php,
 * the same rules App\Domain\Cart\CartService applies
 * (docs/30-operations/50-loyalty.md): a point is worth point_value kuruş,
 * points are earned per 10 TL of the product amount paid (coupons and points
 * deducted, shipping and gift wrapping not added) at the order day's tier
 * rate, and always rounded down.
 */
class LoyaltyProgramPage implements ContentPage
{
    /** The worked example: a member of the second tier with a 1.450 TL cart. */
    public const EXAMPLE_ITEMS = 145000;

    public const EXAMPLE_COUPON_PERCENT = 10;

    public const EXAMPLE_POINTS_USED = 1000;

    /** Points are counted per 10 TL (1000 kuruş). */
    private const EARN_UNIT = 1000;

    /**
     * @return array{
     *     loyalty: array<string, mixed>,
     *     tiers: list<array{name: string, threshold: int, rate: string, rate_value: float, birthday: int, benefits: list<string>, free_shipping: bool}>,
     *     hundredPoints: int,
     *     example: array{tier: string, items: int, coupon: int, coupon_percent: int, points_used: int, points_value: int, shipping: int|null, base: int, rate: string, exact: string, earned: int}
     * }
     */
    public function data(Request $request): array
    {
        $loyalty = (array) config('loyalty');
        $pointValue = (int) $loyalty['point_value'];

        $tiers = array_values(array_map(fn (array $tier): array => [
            'name' => __($tier['name']),
            'threshold' => (int) $tier['threshold'],
            'rate' => self::rate((float) $tier['rate']),
            'rate_value' => (float) $tier['rate'],
            'birthday' => (int) $tier['birthday'],
            'benefits' => array_map(fn (string $benefit): string => __($benefit), $tier['benefits'] ?? []),
            'free_shipping' => (bool) ($tier['free_shipping'] ?? false),
        ], (array) $loyalty['tiers']));

        $rawTiers = array_values((array) $loyalty['tiers']);

        return [
            'loyalty' => $loyalty,
            'tiers' => $tiers,
            'hundredPoints' => 100 * $pointValue,
            'example' => $this->example($rawTiers[1] ?? $rawTiers[0], $tiers[1]['name'] ?? $tiers[0]['name'], $pointValue),
        ];
    }

    /**
     * The worked example of the sum, the way the cart computes it.
     *
     * @param  array<string, mixed>  $tier
     * @return array{tier: string, items: int, coupon: int, coupon_percent: int, points_used: int, points_value: int, shipping: int|null, base: int, rate: string, exact: string, earned: int}
     */
    private function example(array $tier, string $tierName, int $pointValue): array
    {
        $items = self::EXAMPLE_ITEMS;
        $coupon = BigDecimal::of($items)->multipliedBy(self::EXAMPLE_COUPON_PERCENT)->dividedBy(100, 0, RoundingMode::HalfUp)->toInt();
        $pointsValue = self::EXAMPLE_POINTS_USED * $pointValue;
        $base = $items - $coupon - $pointsValue;
        $rate = (string) $tier['rate'];
        $earned = BigDecimal::of($base)->multipliedBy($rate)->dividedBy(self::EARN_UNIT, 0, RoundingMode::Down)->toInt();
        $exact = BigDecimal::of($base)->multipliedBy($rate)->dividedBy(self::EARN_UNIT, 2, RoundingMode::Down)->toFloat();
        $free = (bool) ($tier['free_shipping'] ?? false) || $items >= (int) config('shop.free_shipping');

        return [
            'tier' => $tierName,
            'items' => $items,
            'coupon' => $coupon,
            'coupon_percent' => self::EXAMPLE_COUPON_PERCENT,
            'points_used' => self::EXAMPLE_POINTS_USED,
            'points_value' => $pointsValue,
            'shipping' => $free ? null : (int) config('shop.shipping_fee'),
            'base' => $base,
            'rate' => self::rate((float) $tier['rate']),
            'exact' => self::rate($exact),
            'earned' => $earned,
        ];
    }

    /** A rate or a part of a point without trailing zeros: 1.5 → "1,5", 2.0 → "2", 180.75 → "180,75" (Turkish). */
    public static function rate(float $value): string
    {
        $decimals = strlen(rtrim(substr((string) strrchr(sprintf('%.2f', $value), '.'), 1), '0'));

        return number_text($value, $decimals);
    }
}
