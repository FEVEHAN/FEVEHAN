<?php

namespace Tests\Feature\Pages\Promo;

use App\Models\Product;

/**
 * Gift guide (pages_shop.py › gift_guide): the season's deadline, who the
 * gift is for and their shelves, the budgets, the safe choices, the
 * questions (FAQPage) and the corporate offer.
 */
class GiftGuidePageTest extends PromoPageTestCase
{
    public function test_the_gift_guide_speaks_of_the_season_in_turkish(): void
    {
        $this->travelTo('2026-12-17 10:00:00');

        $response = $this->get(route('gift-guide'));

        $response->assertOk();
        $this->assertTitle($response, 'Yılbaşı Hediye Rehberi')
            ->assertSee('<link rel="canonical" href="'.shop_url('/hediye-rehberi/').'">', false)
            ->assertSee('"@type": "BreadcrumbList"', false)
            ->assertSee('"@type": "CollectionPage"', false)
            ->assertSee('"@type": "ItemList"', false)
            ->assertSee('"@type": "FAQPage"', false)
            ->assertSee('<nav aria-label="Rehberde">', false)
            ->assertSee("Yılbaşından Önce Teslimat İçin Son Gün 22\u{00A0}Aralık")
            ->assertSee("22\u{00A0}Aralık saat 14:00’e kadar verilen siparişler 31 Aralık’tan önce kapıda; kişiye özel etiketli ürünlerde son gün 18\u{00A0}Aralık.")
            ->assertSee('Hediyem yılbaşından önce gelir mi?')
            ->assertSee('Kime Alıyorsunuz?')
            ->assertSee('href="#anneye"', false)
            ->assertSee('<h2 class="title-md" id="anneye">Anneye Hediye</h2>', false)
            ->assertSee('<h2 class="title-md" id="is-arkadasina">İş Arkadaşına Hediye</h2>', false)
            ->assertSee('<div class="lazy" data-lazy>', false)
            ->assertSee("500\u{00A0}TL Altı")
            ->assertSee("Hediye kartı 500–5.000\u{00A0}TL arası, seçtiğiniz gün e-postayla gider; 2 yıl geçerli.")
            ->assertSee('Alıcı 14 gün içinde hediye fişiyle, fiyatı görmeden değiştirir; size haber verilmez.')
            ->assertSee('Her Hediyede')
            ->assertSee('En fazla 200 karakter; notunuz basılıp pakete konur.')
            ->assertSee('25 ve Üzeri Hediye mi?')
            ->assertSee('Ekibinize ya da müşterilerinize 25 adetten itibaren %10–%20 kurumsal fiyat.');
    }

    public function test_each_recipient_tile_gives_its_lowest_price(): void
    {
        $this->get(route('gift-guide'))
            ->assertOk()
            ->assertSee("Masaya sığan · 380,00\u{00A0}TL’den");
    }

    public function test_between_the_last_order_day_and_the_season_the_guide_offers_the_gift_card(): void
    {
        $this->travelTo('2026-12-25 10:00:00');

        $response = $this->get(route('gift-guide'));

        $response->assertOk();
        $this->assertTitle($response, 'Yılbaşı Hediye Rehberi')
            ->assertSee('<meta name="description" content="Anneye, sevgiliye, yeni eve ve iş arkadaşına hediye: bütçeye göre mum, difüzör, tütsü ve hediye kartı.">', false)
            ->assertSee('<strong class="alert__title">Yılbaşından Önce Teslimat İçin Son Gün Geçti</strong>', false)
            ->assertSee('Bugün verilen siparişler yılbaşından önce ulaşmayabilir. Hediye kartı e-postayla hemen gider.')
            ->assertSee('alert--info', false)
            ->assertDontSee('alert--warning', false)
            ->assertDontSee('Aralık saat 14:00')
            ->assertDontSee('son sipariş', false)
            ->assertDontSee('Hediyem yılbaşından önce gelir mi?')
            ->assertSee('Hediyeyi doğrudan alıcıya gönderebilir miyim?');

        $this->get('/en/gift-guide/')
            ->assertOk()
            ->assertSee('The Last Day for Delivery Before New Year Has Passed')
            ->assertSee('Orders placed today may not arrive before New Year. A gift card goes by email at once.')
            ->assertDontSee('Will my gift arrive before New Year?');
    }

    public function test_after_the_season_the_guide_no_longer_names_it(): void
    {
        $this->travelTo('2027-01-02 10:00:00');

        $response = $this->get(route('gift-guide'));

        $response->assertOk();
        $this->assertTitle($response, 'Hediye Rehberi')
            ->assertSee('<h1 class="title-lg">Hediye Rehberi</h1>', false)
            ->assertDontSee('Yılbaşı')
            ->assertDontSee('yılbaşı')
            ->assertDontSee('Son Gün')
            ->assertDontSee('alert--info', false)
            ->assertSee('Kime Alıyorsunuz?');

        $english = $this->get('/en/gift-guide/');

        $english->assertOk()->assertDontSee('New Year');
        $this->assertTitle($english, 'Gift Guide');
    }

    public function test_the_gift_guide_speaks_english(): void
    {
        $this->travelTo('2026-12-17 10:00:00');

        $response = $this->get('/en/gift-guide/');

        $response->assertOk();
        $this->assertTitle($response, 'New Year Gift Guide')
            ->assertSee('<html lang="en"', false)
            ->assertSee("Last Day for Delivery Before New Year: 22\u{00A0}December")
            ->assertSee('Will my gift arrive before New Year?')
            ->assertSee('Who Is It For?')
            ->assertSee('Gifts for Mum')
            ->assertSee('Soft and floral · from')
            ->assertSee('Not Sure of Their Taste?')
            ->assertSee('25 Gifts or More?')
            ->assertSee('Corporate prices 10–20% off from 25 units');
    }

    public function test_a_sold_out_or_hidden_product_is_not_suggested(): void
    {
        Product::query()->where('slug->tr', 'paculi')->update(['published_at' => null]);

        $this->get(route('gift-guide'))
            ->assertOk()
            ->assertDontSee('Paçuli');
    }
}
