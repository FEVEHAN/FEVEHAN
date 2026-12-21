<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\Pages\Concerns\LoadsProductsBySlug;
use App\Enums\LoyaltyTier;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * Personal label (design-system/src/pages_services.py › engraving; decision
 * 0097): the live preview beside the form, the products that take a label,
 * and whether the top tier prints it free (config/loyalty.php › tiers).
 */
class EngravingPage implements ContentPage
{
    use LoadsProductsBySlug;

    /** The products that take a label, in the order the page shows them. */
    public const PRODUCTS = ['amber-ve-sedir', 'siyah-tutun', 'beyaz-kil', 'kuru-gul'];

    /** The setting the panel saves its list in: Turkish slugs, in the order shown. */
    public const SETTING = 'engraving_products';

    /**
     * The products that take a label: the panel's list, else PRODUCTS.
     *
     * @return list<string>
     */
    public static function productSlugs(): array
    {
        $stored = array_values(array_filter(array_map('strval', (array) Setting::get(self::SETTING))));

        return $stored !== [] ? $stored : self::PRODUCTS;
    }

    /** The top tier's benefit that makes the label free. */
    public const FREE_LABEL_BENEFIT = 'Ücretsiz kişiye özel etiket';

    /** The example text the form and the preview start with. */
    public const EXAMPLE = 'Elif ile Can · 12.06.2027';

    /**
     * @return array{products: Collection<int, Product>, labelProduct: ?Product, freeTier: ?string, maxChars: int, example: string}
     */
    public function data(Request $request): array
    {
        $products = $this->productsBySlug(self::productSlugs());
        $gold = LoyaltyTier::Gold;

        return [
            'products' => $products,
            'labelProduct' => $products->first(),
            'freeTier' => in_array(self::FREE_LABEL_BENEFIT, (array) config("loyalty.tiers.{$gold->value}.benefits"), true) ? $gold->label() : null,
            'maxChars' => (int) config('shop.label.chars', 28),
            'example' => __(self::EXAMPLE),
        ];
    }
}
