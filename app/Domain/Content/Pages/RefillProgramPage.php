<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Refill programme (design-system/src/pages_services.py › refill_program;
 * decision 0097): the two halves of the programme (the diffuser refill and
 * returning empty jars), how an empty comes back, the products with a
 * refill, the subscription. Points and the subscription discount come from
 * config; the refill and its saving from the catalogue.
 */
class RefillProgramPage implements ContentPage
{
    use LoadsProductsBySlug;

    /** The refill the programme shows (its price, size and subscription page). */
    public const REFILL = 'amber-ve-sedir-dolum';

    /** The new diffuser the refill is compared with (pages_services._refill_saving). */
    public const DIFFUSER = 'sicak-amber';

    /** The products with a refill, in the order the page shows them. */
    public const PRODUCTS = ['amber-ve-sedir-dolum', 'kuru-gul', 'sicak-amber'];

    /** The setting the panel saves its choice in: {refill, diffuser, products: list of Turkish slugs}. */
    public const SETTING = 'refill_program';

    /**
     * The refill, the diffuser it is compared with and the products shown:
     * the panel's choice (İçerik › Hizmet Sayfaları › Dolum Programı), else the built-in ones.
     *
     * @return array{refill: string, diffuser: string, products: list<string>}
     */
    public static function choice(): array
    {
        $stored = (array) Setting::get(self::SETTING);
        $products = array_values(array_filter(array_map('strval', (array) ($stored['products'] ?? []))));

        return [
            'refill' => (string) (($stored['refill'] ?? null) ?: self::REFILL),
            'diffuser' => (string) (($stored['diffuser'] ?? null) ?: self::DIFFUSER),
            'products' => $products !== [] ? $products : self::PRODUCTS,
        ];
    }

    /**
     * @return array{refill: ?Product, products: Collection<int, Product>, saving: int}
     */
    public function data(Request $request): array
    {
        $choice = self::choice();
        $products = $this->productsBySlug(array_values(array_unique([...$choice['products'], $choice['refill'], $choice['diffuser']])));
        $bySlug = $products->keyBy(fn (Product $product): string => (string) $product->translate('slug', 'tr'));
        $refill = $bySlug->get($choice['refill']);

        return [
            'refill' => $refill,
            'products' => $products->filter(fn (Product $product): bool => in_array($product->translate('slug', 'tr'), $choice['products'], true))->values(),
            'saving' => self::saving($refill?->price, $bySlug->get($choice['diffuser'])?->price),
        ];
    }

    /**
     * How much less the refill costs than a new diffuser, whole percent
     * (the refill against the diffuser's default size, 200 ml: 790 against
     * 1.190 TL is %34); 0 when either price is missing or the refill is
     * not cheaper.
     */
    public static function saving(?int $refillPrice, ?int $diffuserPrice): int
    {
        if ($refillPrice === null || $diffuserPrice === null || $refillPrice <= 0 || $refillPrice >= $diffuserPrice) {
            return 0;
        }

        return (int) round((1 - $refillPrice / $diffuserPrice) * 100);
    }
}
