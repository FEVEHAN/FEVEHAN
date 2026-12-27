<?php

namespace Tests\Feature\CatalogComponents;

use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class ProductCardTest extends TestCase
{
    use BuildsCatalogFixtures;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
    }

    public function test_a_card_on_sale_has_its_quick_actions_and_price(): void
    {
        $product = $this->product(['compare_at_price' => 145000, 'badge_label' => ['label' => '%14 İndirim', 'variant' => 'accent']]);

        $html = $this->squish((string) $this->blade('<x-product-card :product="$product" />', ['product' => $product]));

        $this->assertStringStartsWith('<article class="product-card"><div class="product-card__media">', $html);
        $this->assertSame(2, substr_count($html, 'class="media'), 'A card without photos shows two mock-ups.');
        $this->assertStringContainsString('<div class="product-card__badges"><span class="badge badge--accent">%14 İndirim</span></div>', $html);
        $this->assertStringContainsString('<form class="product-card__action" action="'.route('wishlist.toggle').'" method="post">', $html);
        $this->assertStringContainsString('aria-label="Amber ve Sedir Kokulu Mum favorilere ekle"', $html);
        $this->assertStringContainsString('<form class="product-card__action" action="'.route('cart.add').'" method="post" data-add-to-cart>', $html);
        $this->assertStringContainsString('<input type="hidden" name="product" value="amber-ve-sedir-kokulu-mum">', $html);
        $this->assertStringContainsString('<button class="icon-button icon-button--overlay product-card__quick-add" type="submit" aria-label="Amber ve Sedir Kokulu Mum sepete ekle">', $html);
        $this->assertStringContainsString('<span class="product-card__quick-label" aria-hidden="true">Sepete Ekle</span>', $html);
        $this->assertStringContainsString(
            '<a class="product-card__quick-view js-only" href="https://shop.test/amber-ve-sedir-kokulu-mum?view=quick" data-quick-view>Hızlı Bakış<span class="visually-hidden">: Amber ve Sedir Kokulu Mum</span></a>',
            $html,
        );
        $this->assertStringContainsString(
            '<h3 class="product-card__title"><a class="product-card__link" href="https://shop.test/amber-ve-sedir-kokulu-mum">Amber ve Sedir Kokulu Mum</a></h3>',
            $html,
        );
        $this->assertStringContainsString('<div class="product-card__foot"><div class="price"><span class="price__current price__current--sale">', $html);
        $this->assertStringNotContainsString('price__discount', $html);
        $this->assertStringContainsString('<span class="rating rating--compact">', $html);
        $this->assertStringNotContainsString('data-stock-alert', $html);
    }

    public function test_a_product_in_several_sizes_links_to_the_size_choice(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" />', ['product' => $this->productWithSizes()]);

        $this->assertStringContainsString(
            '<a class="icon-button icon-button--overlay product-card__quick-add" href="https://shop.test/amber-ve-sedir-kokulu-mum#size-choice" aria-label="Amber ve Sedir Kokulu Mum: boyut seç">',
            $html,
        );
        $this->assertStringNotContainsString('data-add-to-cart', $html);
    }

    public function test_a_sold_out_card_offers_the_stock_alert_instead_of_the_cart(): void
    {
        $product = $this->product(['is_sold_out' => true]);

        $html = (string) $this->blade('<x-product-card :product="$product" />', ['product' => $product]);

        $this->assertStringContainsString('<article class="product-card product-card--unavailable">', $html);
        $this->assertStringContainsString('<span class="badge badge--outline">Tükendi</span>', $html);
        $this->assertStringNotContainsString('data-add-to-cart', $html);
        $this->assertStringNotContainsString('data-quick-view', $html);
        $this->assertStringContainsString(
            '<a class="button button--sm product-card__notify" href="https://shop.test/amber-ve-sedir-kokulu-mum#stok-bildirimi" data-stock-alert="amber-ve-sedir-kokulu-mum" data-stock-alert-name="Amber ve Sedir Kokulu Mum" aria-haspopup="dialog">',
            $html,
        );
        $this->assertStringContainsString('<span class="notify__full">Gelince Haber Ver<span class="visually-hidden">: Amber ve Sedir Kokulu Mum</span></span><span class="notify__short" aria-hidden="true">Haber Ver</span>', $html);
        $this->assertStringNotContainsString('rating--compact', $html);

        config(['shop.stock_alert_in_lists' => false]);

        $this->blade('<x-product-card :product="$product" />', ['product' => $product])->assertDontSee('data-stock-alert', false);
    }

    public function test_a_favourite_is_pressed_and_never_asks_for_a_stock_alert(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" in-wishlist :note="[\'Stoka girince e-postayla haber veririz\', \'info\']" />', ['product' => $this->product(['is_sold_out' => true])]);

        $this->assertStringContainsString('aria-label="Amber ve Sedir Kokulu Mum favorilerden çıkar"', $html);
        $this->assertStringContainsString('aria-pressed="true"', $html);
        $this->assertStringContainsString('Stoka girince e-postayla haber veririz', $html);
        $this->assertStringNotContainsString('data-stock-alert', $html);
    }

    public function test_a_favourite_nobody_watches_offers_the_stock_alert(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" in-wishlist />', ['product' => $this->product(['is_sold_out' => true])]);

        $this->assertStringContainsString('aria-pressed="true"', $html);
        $this->assertStringContainsString('data-stock-alert="amber-ve-sedir-kokulu-mum"', $html);
    }

    public function test_a_card_in_the_cart_stays_ticked(): void
    {
        $this->blade('<x-product-card :product="$product" in-cart />', ['product' => $this->product()])
            ->assertSee('aria-label="Amber ve Sedir Kokulu Mum sepete ekle" data-in-cart>', false);
    }

    public function test_the_row_card_is_only_picture_name_and_price(): void
    {
        $html = (string) $this->blade('<x-product-card :product="$product" row />', ['product' => $this->product()]);

        $this->assertStringContainsString('<article class="product-card product-card--row">', $html);
        $this->assertSame(1, substr_count($html, 'class="media'));
        $this->assertStringNotContainsString('data-wishlist', $html);
        $this->assertStringNotContainsString('data-add-to-cart', $html);
        $this->assertStringNotContainsString('rating', $html);
    }

    public function test_a_status_note_sits_between_the_name_and_the_price(): void
    {
        $html = $this->squish((string) $this->blade(
            '<x-product-card :product="$product" :note="[\'Fiyatı düştü\', \'success\']" />',
            ['product' => $this->product()],
        ));

        $this->assertStringContainsString('</h3><p class="status status--success product-card__status">Fiyatı düştü</p><div class="product-card__foot">', $html);
    }

    public function test_the_grid_marks_two_three_and_four_cards(): void
    {
        $products = collect(range(1, 3))->map(fn (int $index) => $this->product(['id' => $index, 'slug' => "urun-{$index}"]));

        $html = (string) $this->blade('<x-product-grid :products="$products" heading="h2" :notes="[\'urun-2\' => [\'Stokta son 2 ürün\', \'warning\']]" />', ['products' => $products]);

        $this->assertStringStartsWith('<ul class="product-grid product-grid--count-3" role="list">', $html);
        $this->assertSame(3, substr_count($html, '<li><article class="product-card">'));
        $this->assertSame(3, substr_count($html, '<h2 class="product-card__title">'));
        $this->assertStringContainsString('<p class="status status--warning product-card__status">Stokta son 2 ürün</p>', $html);

        $five = collect(range(1, 5))->map(fn (int $index) => $this->product(['id' => $index]));

        $this->assertStringStartsWith('<ul class="product-grid" role="list">', (string) $this->blade('<x-product-grid :products="$products" />', ['products' => $five]));
    }

    public function test_the_skeleton_is_hidden_from_screen_readers(): void
    {
        $this->assertSame(
            '<div class="product-card product-card--skeleton" aria-hidden="true"><div class="skeleton skeleton--media"></div><div class="stack stack--sm">'
            .'<div class="skeleton skeleton--title skeleton--w-60"></div><div class="skeleton skeleton--line-sm skeleton--w-40"></div>'
            .'<div class="skeleton skeleton--line-sm skeleton--w-40"></div></div></div>',
            (string) $this->blade('<x-product-card-skeleton />'),
        );
    }

    public function test_the_buy_box_favourite_posts_with_formaction(): void
    {
        $html = (string) $this->blade('<x-wishlist-button :product="$product" label="Favorilere Ekle" form-action />', ['product' => $this->product()]);

        $this->assertStringNotContainsString('<form', $html);
        $this->assertStringContainsString('formaction="'.route('wishlist.toggle').'"', $html);
        $this->assertStringContainsString('name="wishlist" value="amber-ve-sedir-kokulu-mum"', $html);
        $this->assertStringContainsString('data-wishlist', $html);
        $this->assertStringContainsString('aria-label="Favorilere Ekle"', $html);
    }

    public function test_the_scroller_is_a_named_rail_of_cards_with_its_arrows(): void
    {
        $products = [$this->product(), $this->product(['id' => 2, 'slug' => 'bal-ve-vanilya'])];

        $html = $this->squish((string) $this->blade('<x-scroller :products="$products" label="Çok Satanlar" />', ['products' => $products]));

        $this->assertStringStartsWith('<div class="scroller"><ul class="scroller__track" role="list" aria-label="Çok Satanlar" tabindex="0"><li><article class="product-card">', $html);
        $this->assertSame(2, substr_count($html, '<li><article'));

        $controls = (string) $this->blade('<x-scroller-controls />');

        $this->assertStringStartsWith('<div class="scroller__controls js-only">', $controls);
        $this->assertStringContainsString('data-scroll="-1"', $controls);
        $this->assertStringContainsString('aria-label="Önceki ürünler"', $controls);
        $this->assertStringContainsString('data-scroll="1"', $controls);
        $this->assertStringContainsString('aria-label="Sonraki ürünler"', $controls);
    }
}
