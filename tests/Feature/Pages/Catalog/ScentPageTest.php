<?php

namespace Tests\Feature\Pages\Catalog;

use App\Enums\ProductType;
use App\Models\Product;
use App\Models\Scent;

/**
 * A scent's page (pages_services.py › scent): the best-loved format, how
 * the scent opens, its other formats, which to choose, the rooms and the
 * scents that pair with it; at the root address, in both languages.
 */
class ScentPageTest extends CatalogPageTestCase
{
    public function test_the_scent_page_shows_its_formats_in_turkish(): void
    {
        $response = $this->get('/amber-ve-sedir-kokusu/');

        $response->assertOk();
        $this->assertTitle($response, 'Amber ve Sedir')
            ->assertSee('<link rel="canonical" href="'.shop_url('/amber-ve-sedir-kokusu/').'">', false)
            ->assertSee('<link rel="alternate" hreflang="en" href="'.shop_url('/en/amber-and-cedar-scent/').'">', false)
            ->assertSee('<h1 class="title-lg">Amber ve Sedir</h1>', false)
            ->assertSee('href="'.route('scents').'"', false)
            ->assertSee('aria-label="Amber ve Sedir"', false)
            ->assertSee('En Çok Sevilen Biçimi')
            ->assertSee('aria-labelledby="sc-journey"', false)
            ->assertSee('Koku Nasıl Açılır?')
            ->assertSee('aria-labelledby="sc-formats"', false)
            ->assertSee('>Sıcak Amber</a></h3>', false)
            ->assertSee('aria-labelledby="sc-which"', false)
            ->assertSee('Ürün Türlerinin Karşılaştırması')
            ->assertSee('Yaklaşık 45 saat (220 g)')
            ->assertSee('Yeni çubuklarla gelir; yeni şişeden %34 daha ucuz.')
            ->assertSee('aria-labelledby="sc-rooms"', false)
            ->assertSee('aria-labelledby="sc-pairs"', false)
            ->assertSee('"@type": "BreadcrumbList"', false);
    }

    public function test_the_scent_page_speaks_english(): void
    {
        $response = $this->get('/en/amber-and-cedar-scent/');

        $response->assertOk();
        $this->assertTitle($response, 'Amber and Cedar')
            ->assertSee('<link rel="alternate" hreflang="tr" href="'.shop_url('/amber-ve-sedir-kokusu/').'">', false)
            ->assertSee('Its Best-Loved Format')
            ->assertSee('About 45 hours (220 g)')
            ->assertSee('Comparison of Product Types');
    }

    public function test_the_collections_are_listed_in_the_alphabet_of_the_language(): void
    {
        foreach (['Zencefil', 'Çiçek Bahçesi', 'Deniz Tuzu'] as $name) {
            $scent = Scent::factory()->create(['name' => ['tr' => $name, 'en' => $name]]);

            Product::factory()->ofType(ProductType::Candle)->withDefaultVariant()->create(['scent_id' => $scent->getKey()]);
            Product::factory()->ofType(ProductType::RoomSpray)->withDefaultVariant()->create(['scent_id' => $scent->getKey()]);
        }

        /* Byte order would put “Çiçek Bahçesi” after “Zencefil”. */
        $this->get(route('scents'))->assertOk()->assertSeeInOrder(['Çiçek Bahçesi', 'Deniz Tuzu', 'Zencefil']);
    }

    public function test_an_inactive_scent_or_a_second_segment_is_not_found(): void
    {
        $this->get('/amber-ve-sedir-kokusu/ikinci/')->assertNotFound();

        Scent::query()->update(['is_active' => false]);

        $this->get('/amber-ve-sedir-kokusu/')->assertNotFound();
    }
}
