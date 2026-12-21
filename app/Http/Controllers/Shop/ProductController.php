<?php

namespace App\Http\Controllers\Shop;

use App\Domain\Content\Pages\DiscoveryProgramPage;
use App\Domain\Product\GiftCardOptions;
use App\Domain\Product\ProductPage;
use App\Domain\Product\ProductSchema;
use App\Domain\Product\ProductState;
use App\Domain\Product\RecentlyViewed;
use App\Domain\Product\WishlistService;
use App\Enums\ProductStatus;
use App\Models\Product;
use App\Models\User;
use App\Support\Localization\Locales;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The product page (/amber-ve-sedir/; the root namespace's SlugController
 * hands a product over here). One address, drawn in the product's state
 * (pages_shop.py › product): on sale, sold out, pre-order, coming,
 * no longer made, subscription; a gift set and the digital gift card have
 * their own pages. Two more states of the same address, never indexed:
 * ?view=b2b, the corporate price list by quantity, and ?view=quick, the
 * quick view the cards open in a dialog (modules/quickview.js takes its
 * [data-quick-view-content]).
 *
 * Each visit is recorded (RecentlyViewed) for “Son Baktıklarınız” and the
 * browse reminder; a page that shows the visitor's own favourite or the
 * products they looked at is personal (X-Page-Kind: private).
 */
class ProductController
{
    public function __construct(
        private readonly ProductPage $page,
        private readonly RecentlyViewed $recentlyViewed,
        private readonly WishlistService $wishlist,
        private readonly ProductSchema $schema,
    ) {}

    public function show(Request $request, Product $product): Response
    {
        abort_unless($this->isLive($product), 404);

        $this->page->load($product);
        Locales::setAlternates(Locales::alternatesFor($product));

        $user = $request->user() instanceof User ? $request->user() : null;
        $view = $request->query('view');

        if ($view === 'quick') {
            return response()->view('pages.shop.quick-view', [
                'product' => $product,
                'state' => ProductState::of($product),
                'crumbs' => $this->page->crumbs($product, __('Hızlı Bakış')),
                'inWishlist' => $this->wishlist->contains($product, $user),
            ])->header('X-Page-Kind', 'private');
        }

        $this->recentlyViewed->record($product, $user, $request->hasSession() ? $request->session()->getId() : null);

        if (ProductState::of($product) === ProductState::GiftCard) {
            return response()->view('pages.shop.product-gift-card', $this->giftCard($product));
        }

        $state = ProductState::of($product, $view === 'b2b');
        $data = $this->page->data($product, $state, $request);

        if ($state === ProductState::Set) {
            $data['setTerms'] = DiscoveryProgramPage::terms();
        }

        $response = response()->view($state === ProductState::Set ? 'pages.shop.product-set' : 'pages.shop.product', $data);

        if ($user !== null || $data['inWishlist'] || $data['recent']->isNotEmpty()) {
            $response->header('X-Page-Kind', 'private');
        }

        return $response;
    }

    /** Published, active and past its publishing time; a product no longer made keeps its page. */
    private function isLive(Product $product): bool
    {
        return $product->status === ProductStatus::Active
            && $product->published_at !== null
            && $product->published_at->lessThanOrEqualTo(now());
    }

    /**
     * The gift card page (pages_shop.py › product_gift_card).
     *
     * @return array<string, mixed>
     */
    private function giftCard(Product $product): array
    {
        $options = GiftCardOptions::make();

        return [
            'product' => $product,
            'options' => $options,
            'crumbs' => $this->page->crumbs($product),
            'schema' => $this->schema->giftCard($product),
            'faqSchema' => $this->schema->faq($options->faq()),
        ];
    }
}
