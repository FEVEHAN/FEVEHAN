<?php

namespace Tests\Feature\Pages\Services;

use App\Models\Setting;
use PHPUnit\Framework\Attributes\Test;

class GiftWrappingPageTest extends ServicesPageTestCase
{
    #[Test]
    public function the_page_shows_both_boxes_and_the_numbers_from_config(): void
    {
        $response = $this->get('/hediye-paketleme/')->assertOk();

        $this->assertTitle($response, 'Hediye Paketleme');
        $response
            ->assertSee('Standart Hediye Paketi')
            ->assertSee('<span class="badge badge--outline">'.money(config('shop.gift_wrap.box_price')).'</span>', false)
            ->assertSee('En fazla 200 karakter; hazır mesajlardan da seçebilirsiniz.')
            ->assertSee('Alıcı ürünü 14 gün içinde hediye fişiyle değiştirebilir')
            ->assertSee('page-header--media', false)
            ->assertSee(route('gift-guide'), false);
    }

    #[Test]
    public function the_delivery_answer_names_the_seeded_season(): void
    {
        $this->get('/hediye-paketleme/')
            ->assertOk()
            ->assertSee('Yılbaşı döneminde 22 Aralık’a kadar verilen siparişler yılbaşından önce teslim edilir.');
    }

    #[Test]
    public function the_delivery_answer_follows_the_season_setting(): void
    {
        Setting::put('season', ['name' => ['tr' => 'Anneler Günü', 'en' => 'Mother’s Day'], 'last_order' => '2027-05-06']);

        $this->get('/hediye-paketleme/')
            ->assertOk()
            ->assertSee('Anneler Günü döneminde 6 Mayıs’a kadar verilen siparişler Anneler Günü’nden önce teslim edilir.');
    }

    #[Test]
    public function the_wrapping_figures_change_with_config(): void
    {
        config(['shop.gift_wrap' => ['box_price' => 19900, 'note_chars' => 150, 'exchange_days' => 30]]);

        $this->get('/hediye-paketleme/')
            ->assertOk()
            ->assertSee(money(19900))
            ->assertSee('Not kartı örneği: en fazla 150 karakter, basılı yazı.')
            ->assertSee('Alıcı ürünü 30 gün içinde');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/gift-wrapping/')->assertOk();

        $this->assertTitle($response, 'Gift Wrapping');
        $response->assertSee('Wooden Box')->assertSee(money(config('shop.gift_wrap.box_price'), true, 'en'));
    }
}
