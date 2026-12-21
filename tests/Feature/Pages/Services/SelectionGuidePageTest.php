<?php

namespace Tests\Feature\Pages\Services;

use App\Models\Product;
use App\Models\ScentFamily;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;

/**
 * The choosing guide: each room ends in a product, the families are the
 * catalogue's with their counts, the closing band carries the discovery
 * code terms.
 */
class SelectionGuidePageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_turkish_page_guides_to_products(): void
    {
        $response = $this->get('/koku-secim-rehberi/')->assertOk();
        $suggestion = Product::query()->where('slug->tr', 'amber-ve-sedir')->firstOrFail();
        $family = ScentFamily::query()->orderBy('id')->firstOrFail();

        $this->assertTitle($response, 'Koku Seçim Rehberi');
        $response
            ->assertSee('1. Nerede Kullanacaksınız?')
            ->assertSee('Öneri: Amber ve Sedir')
            ->assertSee('href="'.$suggestion->url.'"', false)
            ->assertSee('id="sg-candle"', false)
            ->assertSee('id="sg-diffuser"', false)
            ->assertSee('id="sg-spray"', false)
            ->assertSee($family->name)
            ->assertSee('id="t-odabyklnegrern-caption"', false)
            ->assertSee('Oda Büyüklüğüne Göre Ürün')
            ->assertSee('30 gün içinde büyüğünü alırsanız '.money(30000, false).' indirim', false)
            ->assertSee('href="'.route('discovery-program').'"', false)
            ->assertSee('href="'.route('scent-finder').'"', false);
    }

    #[Test]
    public function a_member_sees_the_same_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/koku-secim-rehberi/')
            ->assertOk()
            ->assertSee('4. Ne Kadar Yoğun?');
    }

    #[Test]
    public function the_band_follows_the_discovery_terms(): void
    {
        config(['shop.discovery' => ['off' => 25000, 'off_large' => 35000, 'days' => 45]]);

        $this->get('/koku-secim-rehberi/')
            ->assertOk()
            ->assertSee('45 gün içinde büyüğünü alırsanız '.money(25000, false).' indirim', false);
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/scent-guide/')->assertOk();

        $this->assertTitle($response, __('Koku Seçim Rehberi', [], 'en'));
        $response->assertSee(__('1. Nerede Kullanacaksınız?', [], 'en'))->assertSee(__('Oda Büyüklüğüne Göre Ürün', [], 'en'));
    }
}
