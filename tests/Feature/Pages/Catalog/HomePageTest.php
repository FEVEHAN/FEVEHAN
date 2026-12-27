<?php

namespace Tests\Feature\Pages\Catalog;

use App\Models\Setting;
use App\Rules\ReservedSlug;

/**
 * The home page (pages_shop.py › home): every section of the template,
 * drawn from the catalogue, in both languages.
 */
class HomePageTest extends CatalogPageTestCase
{
    public function test_the_home_page_shows_every_section_in_turkish(): void
    {
        $this->travelTo('2026-12-17 10:00:00');

        $response = $this->get(route('home'));

        $response->assertOk();
        $this->assertTitle($response, 'Oda Kokusu, Mum ve Tütsü')
            ->assertSee('<html lang="tr"', false)
            ->assertSee('<link rel="canonical" href="'.shop_url('/').'">', false)
            ->assertSee('class="hero-slider hero-slider--full" aria-roledescription="karusel" aria-label="Öne Çıkanlar" data-slider', false)
            ->assertSee('Evin Kokusu, Yavaş Yanan Bir Akşam')
            ->assertSee('href="'.route('collection', $this->category('mum')).'kokulu-mum/"', false)
            ->assertSee('Beş Koku, Tek Kutu: Önce Deneyin')
            ->assertSee('<span class="text-nowrap">e-postanıza</span> 300'."\u{00A0}".'TL indirim kodu gelir.', false)
            ->assertSee('Abonelik · %10 İndirim')
            ->assertSee('Difüzörünüz Bitmeden Dolumu Kapınızda')
            ->assertSee('aria-labelledby="kategoriler"', false)
            ->assertSee('class="collection-grid"', false)
            ->assertSee('aria-labelledby="s-çoksatanlar"', false)
            ->assertSee('class="scroller__track" role="list" aria-label="Çok Satanlar"', false)
            ->assertSee('/oda-kokusu/once-cok-satanlar/', false)
            ->assertSee('class="family-tiles family-tiles--scroll" role="list" aria-label="Kokular"', false)
            ->assertSee('href="'.url('odunsu').'"', false)
            ->assertSee('Yılbaşı · Son sipariş 22 Aralık')
            ->assertSee('Hediyeyi Biz Paketleyelim')
            ->assertSee('aria-labelledby="s-yenigelenler"', false)
            ->assertSee('/oda-kokusu/once-yeniler/', false)
            ->assertSee('aria-label="Alışveriş avantajları"', false)
            ->assertSee('Her Siparişe 2 Deneme Boyu')
            ->assertDontSee('Ücretsiz Hediye Paketi')
            ->assertSee('aria-labelledby="s-rehber"', false)
            ->assertSee('class="editorial-card__meta"', false)
            ->assertSee('Tüm Yazılar');
    }

    public function test_the_gift_band_drops_its_dated_line_once_the_last_order_day_is_over(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<div class="feature-band__text"><h2 class="title-md" id="gift-band">Hediyeyi Biz Paketleyelim</h2>', false)
            ->assertDontSee('Son sipariş 22 Aralık')
            ->assertDontSee('son sipariş: 22 Aralık');
    }

    public function test_the_home_page_has_one_address_and_the_old_shop_addresses_are_gone(): void
    {
        $this->get('/')->assertOk();
        $this->get('/en/')->assertOk();

        foreach (['/magaza/', '/en/shop/'] as $address) {
            $this->get($address)->assertNotFound();
        }
    }

    public function test_the_words_of_the_removed_shop_addresses_cannot_become_a_slug(): void
    {
        $this->assertTrue(ReservedSlug::isReserved('magaza'));
        $this->assertTrue(ReservedSlug::isReserved('shop'));
    }

    public function test_the_home_page_describes_the_shop_and_its_search_for_search_engines(): void
    {
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('"@type": "Organization"', false)
            ->assertSee('"telephone": "+90-850-000-0000"', false)
            ->assertSee('"@type": "WebSite"', false)
            ->assertSee('"urlTemplate": "'.shop_url('/arama/').'?q={search_term_string}"', false);
    }

    public function test_the_home_page_speaks_english(): void
    {
        $response = $this->get($this->english(fn () => route('home')));

        $response->assertOk();
        $this->assertTitle($response, 'Home Fragrance, Candles and Incense')
            ->assertSee('<html lang="en"', false)
            ->assertSee('Explore Subscriptions')
            ->assertSee('Best Sellers')
            ->assertSee('/en/candles/scented-candle/', false)
            ->assertSee('"urlTemplate": "'.shop_url('/en/search/').'?q={search_term_string}"', false);
    }

    public function test_the_panel_slides_replace_the_default_ones(): void
    {
        Setting::put('hero_slides', [[
            'eyebrow' => ['tr' => 'Bahar', 'en' => 'Spring'],
            'title' => ['tr' => 'Bahar Kokuları Geldi', 'en' => 'Spring Scents Are Here'],
            'actions' => [['label' => ['tr' => 'Keşfet', 'en' => 'Explore'], 'href' => '/oda-kokusu/']],
            'shape' => 'bottle',
            'tone' => 'sage',
        ]]);
        cache()->flush();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Bahar Kokuları Geldi')
            ->assertSee('hero-slider--single', false)
            ->assertDontSee('Evin Kokusu, Yavaş Yanan Bir Akşam');
    }
}
