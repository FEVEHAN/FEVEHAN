<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Product\Comparison;
use App\Domain\Product\ProductLookup;
use App\Enums\ProductType;
use App\Models\Product;
use App\View\Storefront;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Product comparison (decision 0151; pages_shop.py › compare, compare_empty):
 * up to four products side by side. One page and one form address, as the
 * design has it: the product page posts product=<slug> (add), the page's
 * own buttons post remove=<slug> or clear=1. The list is Domain\Product\
 * Comparison (the session); the page is personal (noindex, private).
 */
class CompareController
{
    public function __construct(private readonly Comparison $comparison) {}

    public function index(Storefront $storefront): Response
    {
        $products = $this->comparison->products();
        $crumbs = [[__('Ana Sayfa'), route('home')], [__('Ürün Karşılaştırma'), null]];

        if ($products->isEmpty()) {
            return response()->view('pages.shop.compare-empty', ['crumbs' => $crumbs, 'storefront' => $storefront, 'max' => Comparison::MAX]);
        }

        return response()->view('pages.shop.compare', ['crumbs' => $crumbs, 'products' => $products, 'max' => Comparison::MAX]);
    }

    public function store(Request $request, ProductLookup $lookup): RedirectResponse
    {
        $request->validate([
            'product' => ['nullable', 'string', 'max:255'],
            'remove' => ['nullable', 'string', 'max:255'],
            'clear' => ['nullable', 'boolean'],
        ]);

        if ($request->boolean('clear')) {
            $this->comparison->clear();

            return $this->toList()->with('status', __('Karşılaştırma listesi temizlendi.'));
        }

        $slug = (string) ($request->input('remove') ?: $request->input('product'));
        $product = $slug !== '' ? $lookup->bySlug($slug) : null;

        if (! $product instanceof Product) {
            return $this->toList()->with('warning', __('Bu ürünü bulamadık. Sayfayı yenileyip yeniden deneyin.'));
        }

        if ($request->filled('remove')) {
            $this->comparison->remove((int) $product->getKey());

            return $this->toList()->with('status', __(':name karşılaştırmadan çıkarıldı.', ['name' => $product->name]));
        }

        if ($product->type === ProductType::GiftCard) {
            return redirect()->to(url()->previous($product->url), Response::HTTP_SEE_OTHER)
                ->with('warning', __('Hediye kartı karşılaştırılmaz.'));
        }

        if (! $this->comparison->add($product)) {
            return $this->toList()->with('warning', trans_choice('{1} En çok :max ürün karşılaştırılır. Birini çıkarıp yenisini ekleyin.|[0,*] En çok :max ürün karşılaştırılır. Birini çıkarıp yenisini ekleyin.', (int) (Comparison::MAX), ['max' => Comparison::MAX]));
        }

        return $this->toList()->with('status', __(':name karşılaştırmaya eklendi.', ['name' => $product->name]));
    }

    private function toList(): RedirectResponse
    {
        return redirect()->to(route('compare'), Response::HTTP_SEE_OTHER);
    }
}
