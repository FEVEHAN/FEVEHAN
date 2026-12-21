<?php

namespace Tests\Feature\Pages\Services;

use App\Models\Setting;
use PHPUnit\Framework\Attributes\Test;

class RecallsPageTest extends ServicesPageTestCase
{
    #[Test]
    public function without_a_notice_the_page_says_so_and_shows_no_past(): void
    {
        $response = $this->get('/guvenlik-duyurulari/')->assertOk();

        $this->assertTitle($response, 'Güvenlik Duyuruları');
        $response
            ->assertSee('Şu Anda Açık Duyuru Yok')
            ->assertDontSee('Geçmiş Duyurular')
            ->assertSee('href="tel:'.config('shop.company.phone_e164').'"', false)
            ->assertSee('href="tel:112"', false)
            ->assertDontSee('id="rc-open"', false);
    }

    #[Test]
    public function an_open_notice_from_the_setting_comes_first(): void
    {
        Setting::put('recalls', [
            'open' => [[
                'title' => ['tr' => 'Seramik Tütsülük: Çatlak Taban', 'en' => 'Ceramic Holder: Cracked Base'],
                'product' => 'Seramik Tütsülük, Kasım 2026 partisi',
                'risk' => 'Taban ısınınca çatlayabilir.',
                'action' => 'Alıcılara e-posta gönderildi; değişim başladı.',
                'timeline' => [[['tr' => 'Duyuru', 'en' => 'Announcement'], '17 Aralık 2026', 'current']],
            ]],
            'past' => [],
        ]);

        $this->get('/guvenlik-duyurulari/')
            ->assertOk()
            ->assertSee('id="rc-open"', false)
            ->assertSee('Seramik Tütsülük: Çatlak Taban')
            ->assertSee('aria-current="step"', false)
            ->assertSee('<ol class="timeline timeline--stack" role="list">', false)
            ->assertDontSee('Şu Anda Açık Duyuru Yok');
    }

    #[Test]
    public function the_english_page_answers(): void
    {
        $response = $this->get('/en/safety-notices/')->assertOk();

        $this->assertTitle($response, 'Safety Notices');
        $response->assertSee('No Open Notices');
    }
}
