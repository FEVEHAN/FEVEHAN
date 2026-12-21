<?php

namespace App\Domain\Content\Pages;

use App\Domain\Content\PressKit;
use App\Models\Category;
use App\Models\ProductVariant;
use App\Models\ScentFamily;
use App\View\Storefront;
use Illuminate\Http\Request;

/**
 * Press (pages_info.py › press): the words are ServicePageTexts' (İçerik ›
 * Kurumsal Sayfalar) with these tokens; the company in brief (config('shop.company')
 * and the catalogue's numbers: collections, scent families, sizes on
 * sale), the press kit, what was written about us and the press contact
 * (config('shop.company.press')).
 */
class PressPage implements ContentPage
{
    public function __construct(private PressKit $kit, private Storefront $storefront) {}

    /**
     * @return array<string, mixed>
     */
    public function data(Request $request): array
    {
        $company = (array) config('shop.company');

        return [
            'tokens' => [
                'legal' => filled($company['legal'] ?? null) ? (string) $company['legal'] : null,
                'address' => filled($company['address'] ?? null) ? (string) $company['address'] : null,
                'year' => (string) config('shop.company.founded', 2025),
                'collections' => number_text(Category::query()->active()->whereNull('parent_id')->count()),
                'families' => number_text(ScentFamily::query()->count()),
                'sizes' => number_text(ProductVariant::query()->whereHas('product', fn ($products) => $products->visible())->count()),
                'brand' => (string) config('shop.brand'),
            ],
            'kit' => $this->kit->items(),
            'pressMail' => (string) config('shop.company.press'),
            'phone' => $this->storefront->phone(),
            'phoneHref' => $this->storefront->phoneHref(),
        ];
    }
}
