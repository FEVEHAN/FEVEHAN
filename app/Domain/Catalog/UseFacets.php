<?php

namespace App\Domain\Catalog;

use App\Enums\GiftOccasion;
use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * The filters about how a product is used: the room it fills (room[]), how
 * long it burns (burn[]) and what it is a good gift for (occasion[]). Room
 * and burn time come from the sizes a product is sold in, so one product can
 * match several choices; nobody fills them in by hand.
 */
final class UseFacets
{
    /** @return array<string, array{title: string, options: array<string, string>}> */
    public static function groups(): array
    {
        return [
            'room' => ['title' => __('Oda Büyüklüğü'), 'options' => [
                'small' => __('15 m²’ye kadar (yatak odası, banyo)'),
                'medium' => __('20–30 m² (salon)'),
                'large' => __('30 m² ve üzeri'),
            ]],
            'burn' => ['title' => __('Yanma Süresi'), 'options' => [
                'short' => __('25 saate kadar'),
                'medium' => __('25–50 saat'),
                'long' => __('50 saatten uzun'),
            ]],
            'occasion' => ['title' => __('Hediye ve Özel Gün'), 'options' => array_combine(
                array_map(fn (GiftOccasion $occasion): string => $occasion->value, GiftOccasion::cases()),
                array_map(fn (GiftOccasion $occasion): string => $occasion->label(), GiftOccasion::cases()),
            )],
        ];
    }

    /** @return array{room: list<string>, burn: list<string>, occasion: list<string>} */
    public static function of(Product $product): array
    {
        return [
            'room' => $product->variants->flatMap(fn (ProductVariant $variant): array => self::rooms($product, $variant))->unique()->values()->all(),
            'burn' => $product->type === ProductType::Candle
                ? $product->variants->map(fn (ProductVariant $variant): ?string => self::burn($variant))->filter()->unique()->values()->all()
                : [],
            'occasion' => array_values((array) $product->occasions),
        ];
    }

    /**
     * The jar's room (CandleSizes); for a reed diffuser the bottle's. A 100 ml
     * bottle fills a small room with five reeds and a living room with all six
     * (decision 0187); a smaller one a small room, a bigger one a living room.
     *
     * @return list<string>
     */
    private static function rooms(Product $product, ProductVariant $variant): array
    {
        if ($product->type === ProductType::Candle) {
            return in_array($variant->size_code, ['small', 'medium', 'large'], true) ? [$variant->size_code] : [];
        }

        if ($product->type === ProductType::ReedDiffuser && preg_match('/(\d+)\s*ml/u', (string) $variant->translate('name', 'tr', false), $match)) {
            return match (true) {
                (int) $match[1] < 100 => ['small'],
                (int) $match[1] < 150 => ['small', 'medium'],
                default => ['medium'],
            };
        }

        return [];
    }

    /** "45 saat" → medium. */
    private static function burn(ProductVariant $variant): ?string
    {
        if (! preg_match('/(\d+)\s*saat/u', (string) $variant->translate('burn_time', 'tr', false), $match)) {
            return null;
        }

        return match (true) {
            (int) $match[1] <= 25 => 'short',
            (int) $match[1] <= 50 => 'medium',
            default => 'long',
        };
    }
}
