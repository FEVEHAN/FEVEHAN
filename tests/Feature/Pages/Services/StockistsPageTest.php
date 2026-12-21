<?php

namespace Tests\Feature\Pages\Services;

use App\Models\Setting;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Pages\HasSampleShops;

class StockistsPageTest extends ServicesPageTestCase
{
    use HasSampleShops;

    protected function setUp(): void
    {
        parent::setUp();

        $this->putSampleShops();
    }

    #[Test]
    public function without_shops_the_page_keeps_its_texts_and_no_city_list(): void
    {
        Setting::put('stockists', []);

        $this->get('/satis-noktalari/')->assertOk()->assertSee('Sahte Sitelerden Korunun')->assertDontSee('sitemap__count', false);
        $this->get('/istanbul-moda-konsept-magaza/')->assertNotFound();
    }

    #[Test]
    public function the_shops_are_grouped_by_city_with_directions_and_a_phone(): void
    {
        $response = $this->get('/satis-noktalari/')->assertOk();

        $this->assertTitle($response, 'Satış Noktaları');
        $response
            ->assertSee('<a class="chip" href="#st-istanbul">İstanbul</a>', false)
            ->assertSee('<p class="sitemap__count">2 mağaza</p>', false)
            ->assertSee('<p class="sitemap__count">1 mağaza</p>', false)
            ->assertSee('Moda Konsept Mağaza')
            ->assertSee('https://www.google.com/maps/search/?api=1&amp;query=Moda+Konsept+Mağaza+Caferağa+Mah.+Moda+Cad.+No.:+40+Kadıköy', false)
            ->assertSee('href="tel:+902160000000"', false)
            ->assertSee('Yalnız Yetkili Satıcılar')
            ->assertSee(route('wholesale'), false);
    }

    #[Test]
    public function the_shops_come_from_the_setting(): void
    {
        Setting::put('stockists', [
            ['key' => 'bursa', 'name' => ['tr' => 'Bursa', 'en' => 'Bursa'], 'shops' => [
                ['name' => ['tr' => 'Nilüfer Konsept', 'en' => 'Nilüfer Concept'], 'address' => 'Nilüfer Cad. No.: 5, Nilüfer',
                    'hours' => ['tr' => 'Her gün 10:00–20:00', 'en' => 'Every day 10:00–20:00'], 'phone' => '+902240000000', 'phone_text' => '0224 000 00 00'],
            ]],
        ]);

        $this->get('/satis-noktalari/')
            ->assertOk()
            ->assertSee('id="st-bursa"', false)
            ->assertSee('Nilüfer Konsept')
            ->assertDontSee('Moda Konsept Mağaza');

        $this->get('/en/stockists/')->assertOk()->assertSee('Nilüfer Concept')->assertSee('Every day 10:00–20:00');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/stockists/')->assertOk();

        $this->assertTitle($response, 'Stockists');
        $response->assertSee('Moda Concept Store')->assertSee('Weekdays 10:00–20:00');
    }

    #[Test]
    public function a_shop_has_its_own_page_in_both_languages(): void
    {
        $this->get('/istanbul-moda-konsept-magaza/')
            ->assertOk()
            ->assertSee('Caferağa Mah. Moda Cad. No.: 40, Kadıköy, İstanbul')
            ->assertSee('"@type": "Store"', false)
            ->assertSee('/en/istanbul-moda-konsept-magaza/', false)
            ->assertDontSee('Mağazadan Teslim');

        $this->get('/en/istanbul-moda-konsept-magaza/')->assertOk()->assertSee('Moda Concept Store');
        $this->get('/olmayan-magaza/')->assertNotFound();
        $this->get('/satis-noktalari/')->assertOk()->assertSee('Sahte Sitelerden Korunun')->assertSee('/istanbul-moda-konsept-magaza/', false);
    }
}
