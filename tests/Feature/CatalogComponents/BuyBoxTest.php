<?php

namespace Tests\Feature\CatalogComponents;

use Illuminate\Support\Fluent;
use Tests\Feature\CatalogComponents\Concerns\BuildsCatalogFixtures;
use Tests\TestCase;

class BuyBoxTest extends TestCase
{
    use BuildsCatalogFixtures;

    /** Thursday morning, three and a half hours before the cut-off. */
    private const THURSDAY_MORNING = '2026-12-17 10:30:00';

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        app()->setLocale('tr');
        config(['shop.free_shipping' => 150000, 'shop.cutoff_hour' => '14:00', 'shop.return_days' => 14, 'loyalty.tiers.member.rate' => 1]);
    }

    public function test_the_promise_counts_down_to_todays_cut_off(): void
    {
        $html = $this->squish((string) $this->blade(
            '<x-product.delivery-promise :product="$product" :season="[\'name\' => \'Yılbaşı\', \'goal\' => \'Yılbaşına\', \'last_order\' => \'2026-12-22\']" :now="$now" />',
            ['product' => $this->product(), 'now' => self::THURSDAY_MORNING],
        ));

        $this->assertStringStartsWith('<div class="delivery-promise"><p class="delivery-promise__row"><svg', $html);
        $this->assertStringContainsString(
            '<span><strong>18–21 Aralık</strong> arası kapınızda. <span class="delivery-promise__cutoff" data-cutoff="2026-12-17T14:00:00+03:00" data-cutoff-eta="21–22 Aralık">3 saat 30 dakika içinde siparişte bugün kargoda.</span></span>',
            $html,
        );
        $this->assertStringContainsString("<span>Kargo 1.500,00\u{a0}TL üzeri ücretsiz; bu ürünle <strong data-variant-target=\"left\">250,00\u{a0}TL</strong> kaldı.</span>", $html);
        $this->assertStringContainsString('<span>14 gün içinde ücretsiz iade. <a href="'.route('shipping-returns').'">Koşullar</a></span>', $html);
        $this->assertStringContainsString('<span>Peşin fiyatına 3 taksit. <a href="#installments">Taksit Seçenekleri</a></span>', $html);
        $this->assertStringContainsString('<span>Üyeler bu üründen <strong>125 puan</strong> kazanır. <a href="'.route('loyalty-program').'">Puan Programı</a></span>', $html);
        $this->assertStringContainsString('<p class="delivery-promise__row delivery-promise__row--season"><svg', $html);
        $this->assertStringContainsString('<span>Yılbaşına yetişmesi için son sipariş: <strong>22 Aralık</strong>.</span>', $html);
    }

    public function test_after_the_cut_off_the_parcel_leaves_on_the_next_working_day(): void
    {
        $wednesday = (string) $this->blade('<x-product.delivery-promise :product="$product" :season="false" now="2026-12-16 15:00:00" short />', ['product' => $this->product()]);

        $this->assertStringContainsString('<strong>18–21 Aralık</strong> arası kapınızda. <span class="delivery-promise__cutoff">Bugünün kargosu kapandı; siparişiniz yarın kargoda.</span>', $wednesday);
        $this->assertStringNotContainsString('data-cutoff', $wednesday);
        $this->assertStringNotContainsString('Taksit', $wednesday);
        $this->assertStringNotContainsString('puan', $wednesday);

        $friday = (string) $this->blade('<x-product.delivery-promise :product="$product" :season="false" now="2026-12-18 15:00:00" />', ['product' => $this->product()]);

        $this->assertStringContainsString('<strong>22–23 Aralık</strong> arası kapınızda.</span>', $friday);
        $this->assertStringNotContainsString('delivery-promise__cutoff', $friday);
        $this->assertStringNotContainsString('delivery-promise__row--season', $friday);
    }

    public function test_free_shipping_is_said_when_the_product_reaches_it(): void
    {
        $this->blade('<x-product.delivery-promise :product="$product" :season="false" :now="$now" />', ['product' => $this->product(['price' => 189000]), 'now' => self::THURSDAY_MORNING])
            ->assertSee('Bu üründe kargo ücretsiz.')
            ->assertDontSee('data-variant-target="left"', false);
    }

    public function test_a_product_in_sizes_is_bought_from_one_form(): void
    {
        $product = $this->productWithSizes(['compare_at_price' => null]);

        $html = $this->squish((string) $this->blade(
            '<x-buy-box :product="$product" :season="false" :now="$now" :sizes="$sizes" />@stack(\'dock\')',
            ['product' => $product, 'now' => self::THURSDAY_MORNING, 'sizes' => [['small', 'Küçük', '120 g', '25–30 saat', '10 m²’ye kadar']]],
        ));

        $this->assertStringStartsWith('<div class="stack stack--md" data-buy-box><div class="product-header"><p class="product-header__eyebrow">Kokulu Mum</p>', $html);
        $this->assertStringContainsString('<h1 class="product-header__title">Amber ve Sedir Kokulu Mum</h1><a class="rating" href="#reviews-title">', $html);
        $this->assertStringContainsString("<span class=\"price__current\" data-variant-target=\"price\">1.250,00\u{a0}TL</span>", $html);
        $this->assertStringContainsString('<form class="buy-box" id="buy-form" action="'.route('cart.add').'" method="post" data-add-to-cart>', $html);
        $this->assertStringContainsString('<fieldset class="buy-box__section" id="size-choice">', $html);
        $this->assertStringContainsString('<span class="buy-box__label-value">Orta</span>', $html);
        $this->assertStringContainsString('value="medium" checked', $html);
        $this->assertStringContainsString("data-variant-price=\"690,00\u{a0}TL\"", $html);
        $this->assertStringContainsString("data-variant-left=\"810,00\u{a0}TL\"", $html);
        $this->assertStringContainsString('<div class="option option--unavailable">', $html);
        $this->assertStringContainsString('<details class="size-guide">', $html);
        $this->assertStringContainsString('<div class="buy-box__actions"><div class="quantity" data-quantity>', $html);
        $this->assertStringContainsString('id="qty"', $html);
        $this->assertStringContainsString('formaction="'.route('wishlist.toggle').'"', $html);
        $this->assertStringContainsString('data-variant-target="submit"', $html);
        $this->assertStringContainsString('<a class="button button--primary buy-box__notify" href="#stock-alert" data-stock-alert="amber-ve-sedir-kokulu-mum"', $html);
        $this->assertStringNotContainsString('stok-bildirimi', $html);
        $this->assertStringContainsString('<div class="delivery-promise">', $html);
        $this->assertStringContainsString('<div class="buy-box__links"><a href="#details">Ürün Bilgileri</a><a href="'.route('shipping-returns').'">Kargo ve İade</a>', $html);
        $this->assertStringContainsString('data-share', $html);
        $this->assertStringContainsString('<section class="sticky-buy" hidden data-sticky-buy aria-label="Hızlı satın alma"><div class="sticky-buy__info"><span class="sticky-buy__title">Amber ve Sedir Kokulu Mum</span>', $html);
        $this->assertStringContainsString('form="buy-form"', $html);
    }

    public function test_the_size_in_the_address_is_chosen_by_code_or_by_stock_code(): void
    {
        $product = $this->product(['variants' => [
            $this->variant(['sku' => 'COK-100', 'name' => '100 ml', 'size_code' => null]),
            $this->variant(['sku' => 'COK-050', 'name' => '50 ml', 'size_code' => null, 'price' => 59000, 'is_default' => false, 'sort' => 2]),
        ]]);
        $render = fn (Fluent $product): string => (string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" />@stack(\'dock\')', ['product' => $product, 'now' => self::THURSDAY_MORNING]);

        request()->merge(['size' => 'COK-050']);
        $html = $render($product);
        $this->assertStringContainsString('value="COK-050" checked', $html);
        $this->assertStringNotContainsString('value="COK-100" checked', $html);

        request()->merge(['size' => 'small']);
        $this->assertStringContainsString('value="small" checked', $render($this->productWithSizes()));
    }

    public function test_a_single_size_names_it_in_the_eyebrow_and_warns_of_low_stock(): void
    {
        $product = $this->product(['variants' => [$this->variant(['stock' => 3])], 'compare_at_price' => 145000]);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" :sticky="false" />@stack(\'dock\')', ['product' => $product, 'now' => self::THURSDAY_MORNING]));

        $this->assertStringContainsString('<p class="product-header__eyebrow">Kokulu Mum · 220 g</p>', $html);
        $this->assertStringNotContainsString('size-choice', $html);
        $this->assertStringNotContainsString('data-stock-alert', $html);
        $this->assertStringContainsString('<p class="status status--warning buy-box__stock">Stokta son 3 ürün</p>', $html);
        $this->assertStringContainsString('max="3"', $html);
        $this->assertStringNotContainsString('sticky-buy', $html);
    }

    public function test_a_chosen_size_that_is_sold_out_marks_the_box(): void
    {
        request()->merge(['size' => 'large']);

        $html = (string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" />@stack(\'dock\')', ['product' => $this->productWithSizes(), 'now' => self::THURSDAY_MORNING]);

        $this->assertStringContainsString('<div class="stack stack--md" data-buy-box data-variant-out>', $html);
        $this->assertStringContainsString('data-add-to-cart data-variant-out>', $html);
        $this->assertStringContainsString('aria-label="Hızlı satın alma" data-variant-out>', $html);
        $this->assertStringContainsString('value="large" checked', $html);
    }

    public function test_a_page_drawn_with_a_sold_out_size_carries_the_alert_form_for_visitors_without_scripts(): void
    {
        request()->merge(['size' => 'large']);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" />', ['product' => $this->productWithSizes(), 'now' => self::THURSDAY_MORNING]));

        $this->assertStringContainsString('<a class="button button--primary buy-box__notify" href="#stok-bildirimi" data-stock-alert="amber-ve-sedir-kokulu-mum"', $html);
        $this->assertStringContainsString('<noscript id="stok-bildirimi"><form class="stack stack--sm" action="'.route('stock-alert.store').'" method="post">', $html);
        $this->assertStringContainsString('<input type="hidden" name="product" value="amber-ve-sedir-kokulu-mum"><input type="hidden" name="size" value="large">', $html);
        $this->assertSame(1, substr_count($html, 'id="stok-bildirimi"'));
    }

    public function test_a_subscription_product_offers_both_ways_to_buy(): void
    {
        config(['shop.subscription' => ['discount' => 10, 'intervals' => [1, 2, 3], 'default' => 2]]);
        $product = $this->product(['is_subscribable' => true]);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" />@stack(\'dock\')', ['product' => $product, 'now' => self::THURSDAY_MORNING]));

        $this->assertStringContainsString("<span class=\"price__current\" data-variant-target=\"price\">1.125,00\u{a0}TL</span>", $html);
        $this->assertStringContainsString('<fieldset class="buy-box__section purchase-options"><legend class="buy-box__label">Satın Alma Şekli</legend>', $html);
        $this->assertStringContainsString("value=\"once\" data-variant-price=\"1.250,00\u{a0}TL\" data-variant-submit=\"Sepete Ekle\"", $html);
        $this->assertStringContainsString("value=\"subscribe\" checked data-variant-price=\"1.125,00\u{a0}TL\" data-variant-submit=\"Abone Ol\"", $html);
        $this->assertStringContainsString('<span class="option-card__title">Abone Olun, %10 İndirim</span>', $html);
        $this->assertStringContainsString('value="2" checked><span class="segmented__label">2 Ayda Bir</span>', $html);
        $this->assertStringContainsString('<span class="segmented__label">Her Ay</span>', $html);
        $this->assertStringContainsString('Abonelikte kargo her zaman ücretsiz.', $html);
        $this->assertStringContainsString('<a href="'.route('subscriptions').'">Aboneliklerim</a>', $html);
        $this->assertStringContainsString('>Abone Ol</', $html);
    }

    public function test_a_preorder_says_when_it_ships(): void
    {
        $product = $this->product(['availability' => 'preorder', 'available_at' => '2027-01-11']);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" :now="$now" />@stack(\'dock\')', ['product' => $product, 'now' => self::THURSDAY_MORNING]));

        $this->assertStringContainsString('<div class="alert alert--info">', $html);
        $this->assertStringContainsString('ürün <strong>11 Ocak 2027</strong>’de kargoya verilir.', $html);
        $this->assertStringContainsString('<span><strong>11 Ocak 2027</strong>’de kargoda, 12–13 Ocak arası kapınızda.</span>', $html);
        $this->assertStringContainsString('Sepetinizdeki diğer ürünler bekletilmez; ayrı kargoyla hemen gönderilir.', $html);
        $this->assertStringContainsString('>Ön Sipariş Ver</', $html);
        $this->assertStringNotContainsString('buy-box__stock', $html);
    }

    public function test_a_sold_out_product_takes_a_stock_alert_instead(): void
    {
        $product = $this->productWithSizes(['is_sold_out' => true]);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" />@stack(\'dock\')', ['product' => $product]));

        $this->assertStringContainsString('<div class="alert alert--neutral">', $html);
        $this->assertStringContainsString('<strong class="alert__title">Tükendi</strong><span>Stoka girince size e-posta gönderelim.</span>', $html);
        $this->assertStringContainsString('<form class="stack stack--sm" id="stok-bildirimi" action="'.route('stock-alert.store').'" method="post" data-submit-once>', $html);
        $this->assertStringContainsString('form="stok-bildirimi"', $html);
        $this->assertStringContainsString('id="notify-email"', $html);
        $this->assertStringContainsString('Gelince Haber Ver', $html);
        $this->assertStringContainsString('<a href="'.route('stock-alerts').'">Stok Bildirimlerim</a>', $html);
        $this->assertStringContainsString('Benzer Kokulara Göz At', $html);
        $this->assertStringNotContainsString('buy-form', $html);
        $this->assertStringNotContainsString('sticky-buy', $html);
    }

    public function test_an_upcoming_product_offers_the_launch_alert(): void
    {
        $product = $this->product(['availability' => 'upcoming', 'available_at' => '2027-01-15']);

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :season="false" />', ['product' => $product]));

        $this->assertStringContainsString('<strong class="alert__title">Satışa 15 Ocak 2027’de Çıkıyor</strong>', $html);
        $this->assertStringContainsString('Satışa Çıkınca Haber Ver', $html);
        $this->assertStringContainsString('Favorilerinize ekleyin; satışa çıkınca listenizde görünür.', $html);
    }

    public function test_a_discontinued_product_points_to_the_closest_ones(): void
    {
        $product = $this->product(['availability' => 'discontinued']);
        $alternatives = [$this->product(['id' => 2, 'name' => 'Bal ve Vanilya Kokulu Mum', 'slug' => 'bal-ve-vanilya-kokulu-mum'])];

        $html = $this->squish((string) $this->blade('<x-buy-box :product="$product" :alternatives="$alternatives" />', ['product' => $product, 'alternatives' => $alternatives]));

        $this->assertStringContainsString("<p class=\"text-secondary\">Son satış fiyatı 1.250,00\u{a0}TL · Artık satılmıyor</p>", $html);
        $this->assertStringContainsString('<strong class="alert__title">Üretimi Durduruldu</strong>', $html);
        $this->assertStringContainsString('<h2 class="title-sm" id="alt-title">Kokusuna En Yakın Ürünler</h2>', $html);
        $this->assertStringContainsString('<article class="product-card product-card--row">', $html);
        $this->assertStringContainsString('href="'.route('scent-finder').'"', $html);
        $this->assertStringNotContainsString('stok-bildirimi', $html);
    }

    public function test_the_bundle_sums_the_ticked_products(): void
    {
        $products = [
            $this->product(),
            $this->product(['name' => 'Fitil Makası', 'slug' => 'fitil-makasi', 'price' => 39000, 'reason' => 'Fitili her yakışta 5 mm’ye keser.']),
        ];

        $html = $this->squish((string) $this->blade('<x-bundle :products="$products" lead="Mumla birlikte en çok alınanlar." />', ['products' => $products]));

        $this->assertStringStartsWith('<section class="bundle" aria-labelledby="bundle-title"><div class="stack stack--xs"><h2 class="title-md" id="bundle-title">Birlikte Alın</h2>', $html);
        $this->assertStringContainsString('<form class="bundle__form" action="'.route('cart.add').'" method="post" data-add-to-cart data-bundle>', $html);
        $this->assertStringContainsString('name="bundle[]" value="fitil-makasi" checked data-price="390.00"', $html);
        $this->assertStringContainsString('<span class="bundle__why">Fitili her yakışta 5 mm’ye keser.</span>', $html);
        $this->assertStringContainsString("Toplam <strong data-bundle-total>1.640,00\u{a0}TL</strong>", $html);
        $this->assertStringContainsString('data-bundle-submit', $html);
        $this->assertStringContainsString('2 Ürünü Sepete Ekle', $html);
    }
}
