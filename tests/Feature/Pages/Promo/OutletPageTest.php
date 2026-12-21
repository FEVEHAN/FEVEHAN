<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * The sale (pages_promo.py › outlet): the discounted products with their
 * struck-through price (the lowest of the 10 days before the discount),
 * the product type chips and the order.
 */
class OutletPageTest extends PromoPageTestCase
{
    public function test_the_sale_lists_the_discounted_products_in_turkish(): void
    {
        $response = $this->get(route('outlet'));

        $response->assertOk();
        $this->assertTitle($response, 'İndirimler')
            ->assertSee('<link rel="canonical" href="'.shop_url('/indirim/').'">', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('İndirimdeki tüm ürünler. Üstü çizili fiyat, indirimden önceki 10 günün en düşük fiyatıdır.')
            ->assertSee('<nav aria-label="Ürün Türü">', false)
            ->assertSee('<a class="chip" href="'.route('outlet').'" aria-current="page">Tümü</a>', false)
            ->assertSee('<p class="toolbar__count" role="status">5 ürün</p>', false)
            ->assertSee('<select class="select" id="sale-sort" name="sort">', false)
            ->assertSee('Kuru Gül')
            ->assertSee('Mango Oda Kokusu')
            ->assertSee('<s class="price__compare">', false)
            ->assertSee('İndirimde Neler Aynı Kalır?')
            ->assertSee('14 Gün İçinde İade')
            ->assertSee('Kodlu Kampanyalar da Var')
            ->assertSee('href="'.route('campaigns').'"', false)
            ->assertDontSee('<meta name="robots"', false);

        $this->assertSame(5, substr_count((string) $response->getContent(), '<article class="product-card'));
    }

    public function test_the_struck_through_price_is_the_variants_previous_price(): void
    {
        $this->get(route('outlet'))
            ->assertOk()
            ->assertSeeInOrder(['Mango Oda Kokusu', '552,00', '690,00'], false);
    }

    public function test_the_sale_speaks_english(): void
    {
        $response = $this->get('/en/sale/');

        $response->assertOk();
        $this->assertTitle($response, 'Sale')
            ->assertSee('<html lang="en"', false)
            ->assertSee('All products on sale. The crossed-out price is the lowest price in the 10 days before the discount.')
            ->assertSee('5 products')
            ->assertSee('Highest Discount')
            ->assertSee('What Stays the Same on Sale?')
            ->assertSee('Returns Within 14 Days')
            ->assertSee('/en/offers/"', false);
    }

    public function test_a_chip_narrows_the_sale_to_one_product_type(): void
    {
        $response = $this->get(route('outlet', ['category' => 'incense']));

        $response->assertOk()
            ->assertSee('<meta name="robots" content="noindex, follow">', false)
            ->assertSee('<p class="toolbar__count" role="status">1 ürün</p>', false)
            ->assertSee('<input type="hidden" name="category" value="incense">', false)
            ->assertSee('Paçuli')
            ->assertDontSee('Kuru Gül')
            ->assertSee('aria-current="page">Tütsü</a>', false);
    }

    public function test_the_sale_is_ordered_by_the_highest_discount_first_unless_asked_otherwise(): void
    {
        $this->get(route('outlet'))->assertSeeInOrder(['Mango Oda Kokusu', 'Kuru Gül', 'Beyaz Kil', 'Siyah Tütün', 'Paçuli']);

        $this->get(route('outlet', ['sort' => 'price_asc']))
            ->assertSee('<option value="price_asc" selected>', false)
            ->assertSeeInOrder(['Paçuli', 'Mango Oda Kokusu', 'Siyah Tütün', 'Kuru Gül', 'Beyaz Kil']);
    }

    public function test_an_unknown_order_or_type_is_ignored(): void
    {
        $this->get(route('outlet', ['sort' => 'cheapest', 'category' => 'boyle-bir-tur-yok']))
            ->assertOk()
            ->assertSee('<p class="toolbar__count" role="status">5 ürün</p>', false);
    }

    public function test_the_sale_says_so_when_nothing_is_discounted(): void
    {
        ProductVariant::query()->update(['compare_at_price' => null]);

        $this->get(route('outlet'))
            ->assertOk()
            ->assertSee('Şu An İndirimde Ürün Yok')
            ->assertDontSee('class="toolbar"', false)
            ->assertSee('Kodlu Kampanyalar da Var');
    }

    public function test_a_hidden_product_is_not_on_the_sale(): void
    {
        Product::query()->where('slug->tr', 'kuru-gul')->update(['published_at' => null]);

        $response = $this->get(route('outlet'))->assertOk()->assertSee('<p class="toolbar__count" role="status">4 ürün</p>', false);

        $this->assertSame(4, substr_count((string) $response->getContent(), '<article class="product-card'));
    }
}
