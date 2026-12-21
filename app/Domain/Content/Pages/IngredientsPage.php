<?php

namespace App\Domain\Content\Pages;

use App\Enums\ProductType;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Ingredients and safety (pages_info.py › ingredients): the allergens each
 * product on sale declares (details.allergens), best sellers first, the
 * support address for the documents sent on request, whether a safety data
 * sheet is there to download, and what the shop claims for all products
 * (Ayarlar › Şirket › Ürün Beyanları). A scented product with no allergens
 * written is listed too: a missing row would read as "none".
 */
class IngredientsPage implements ContentPage
{
    /** Products with fragrance in them. */
    private const SCENTED = [
        ProductType::Candle, ProductType::ReedDiffuser, ProductType::RoomSpray, ProductType::Incense, ProductType::GiftSet, ProductType::Refill,
    ];

    /**
     * @return array{allergens: Collection<int, array{0: string, 1: string, 2: string, 3: string}>, email: string, hasSheets: bool, claims: list<string>}
     */
    public function data(Request $request): array
    {
        $allergens = Product::query()
            ->visible()
            ->orderByDesc('sales_90d')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product): bool => filled($product->detail('allergens')) || in_array($product->type, self::SCENTED, true))
            ->map(fn (Product $product): array => [$product->name, $product->url, $product->kind_label, match (true) {
                filled($product->detail('allergens')) => tr_ucfirst(trim((string) $product->detail('allergens'))),
                filled($product->detail('allergens_note')) => (string) $product->detail('allergens_note'),
                default => __('Ürünün etiketinde yazar.'),
            }])
            ->values();

        return [
            'allergens' => $allergens,
            'email' => (string) config('shop.company.email'),
            'hasSheets' => collect(Storage::disk('local')->files('legal/gbf'))->contains(fn (string $file): bool => str_ends_with($file, '.pdf')),
            'claims' => array_values((array) config('shop.company.claims')),
        ];
    }
}
