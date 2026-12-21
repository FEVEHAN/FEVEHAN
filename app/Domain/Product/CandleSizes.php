<?php

namespace App\Domain\Product;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\ProductVariant;

/**
 * The candle jars side by side (pages_shop.py › size_guide, decision
 * 0073): every candle is poured into the same three jars, so the measures
 * and the room each one suits are the jar's; the weight's line and the
 * burn time are the size's own. Only for a candle sold in more than one
 * of them.
 */
class CandleSizes
{
    /**
     * @return list<array{code: string, name: string, meta: string, burn: string, room: string}>
     */
    public static function for(Product $product): array
    {
        if ($product->type !== ProductType::Candle) {
            return [];
        }

        $jars = [
            'small' => [__('Küçük'), __('90 g · Ø 7 × 7 cm'), __('10–15 m² · yatak odası, banyo')],
            'medium' => [__('Orta'), __('220 g · Ø 8,5 × 9 cm'), __('20–30 m² · salon, çalışma odası')],
            'large' => [__('Büyük'), __('450 g · Ø 10 × 11 cm'), __('30–40 m² · geniş salon, açık mutfak')],
        ];

        $rows = $product->variants
            ->filter(fn (ProductVariant $variant): bool => isset($jars[$variant->size_code]))
            ->map(fn (ProductVariant $variant): array => [
                'code' => (string) $variant->size_code,
                'name' => $jars[$variant->size_code][0],
                'meta' => $jars[$variant->size_code][1],
                'burn' => (string) ($variant->burn_time ?? ''),
                'room' => $jars[$variant->size_code][2],
            ])
            ->values()
            ->all();

        return count($rows) > 1 ? $rows : [];
    }
}
